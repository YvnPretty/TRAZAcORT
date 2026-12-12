<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Support\ProjectAccess;
use App\Support\PublicGitSource;
use App\Support\RepositoryIndex;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class ProjectSourceController extends Controller
{
    public function __invoke(Request $request, Project $project): JsonResponse
    {
        $input = $request->validate([
            'commit' => ['required', 'string', 'regex:/\A[a-f0-9]{40}\z/i'],
            'path' => ['nullable', 'string', 'max:800'],
            'mode' => ['nullable', 'in:index,file'],
        ]);
        $link = ProjectAccess::repository($request->user(), $project->id);
        abort_unless($link, 404, 'El proyecto no tiene un repositorio vinculado.');
        $repo = $link->repository;
        $path = $input['path'] ?? '';
        $sha = strtolower($input['commit']);
        $segments = $path === '' ? [] : explode('/', $path);
        foreach ($segments as $segment) {
            abort_if($segment === '' || $segment === '.' || $segment === '..' || str_contains($segment, '\\')
                || preg_match('/[\x00-\x1f\x7f]/', $segment), 422, 'La ruta no es válida.');
            abort_if(self::sensitive($segment), 403, 'Este archivo no se muestra en el explorador.');
        }
        if ($mode = $input['mode'] ?? null) {
            try {
                $index = RepositoryIndex::get($repo, $link->branch, $sha, self::sensitive(...));
            } catch (LockTimeoutException) {
                abort(503, 'El árbol todavía se está preparando. Vuelve a intentar.');
            }
            if ($mode === 'index') {
                return response()->json($index)->header('Cache-Control', 'no-store');
            }
            abort_unless(((array) $index['paths'])[$path] ?? null, 404, 'No se encontró el archivo en el árbol.');
            abort_unless(((array) $index['paths'])[$path] === 'file', 422, 'La ruta corresponde a una carpeta.');
            $fileKey = 'repo-file:v1:'.hash('sha256', "$repo\n$sha\n$path");
            $file = Cache::remember($fileKey, 3600, fn () => PublicGitSource::readText($repo, $sha, $segments));

            return response()->json($file)->header('Cache-Control', 'no-store');
        }
        $key = 'github-source:'.hash('sha256', "$repo\n{$link->branch}\n$sha\n$path");
        $data = Cache::remember($key, 3600, function () use ($repo, $sha, $segments, $link) {
            $suffix = $segments ? '/'.implode('/', array_map('rawurlencode', $segments)) : '';
            try {
                $response = Http::withHeaders([
                    'Accept' => 'application/vnd.github+json',
                    'X-GitHub-Api-Version' => '2022-11-28',
                    'User-Agent' => 'TrazaCost-Project-Source',
                ])->withOptions(['allow_redirects' => false])->connectTimeout(3)->timeout(7)
                    ->get('https://api.github.com/repos/'.$repo.'/contents'.$suffix, ['ref' => $sha]);
            } catch (ConnectionException) {
                abort(502, 'No fue posible conectar con GitHub.');
            }
            if (in_array($response->status(), [403, 429], true)) {
                return PublicGitSource::load($repo, $link->branch, $sha, $segments,
                    static fn ($name) => !self::sensitive($name));
            }
            abort_if($response->status() === 404, 404, 'Esta ruta no existe en el commit seleccionado.');
            $body = $response->json();
            abort_if(!$response->successful() || !is_array($body), 502, 'No se pudo leer el contenido en GitHub.');

            if (array_is_list($body)) {
                $entries = collect($body)->filter(fn ($item) =>
                    in_array($item['type'] ?? '', ['dir', 'file'], true) &&
                    is_string($item['name'] ?? null) && is_string($item['path'] ?? null) &&
                    !self::sensitive($item['name']) && empty($item['submodule_git_url']))
                    ->sortBy(fn ($item) => [$item['type'] !== 'dir', strtolower($item['name'])])->values();

                return [
                    'kind' => 'directory', 'limited' => $entries->count() > 250 || count($body) >= 1000,
                    'entries' => $entries->take(250)->map(fn ($item) => array_intersect_key($item,
                        array_flip(['name', 'path', 'type'])))->all(),
                ];
            }

            if (($body['type'] ?? '') !== 'file' || !empty($body['submodule_git_url'])
                || ($body['size'] ?? 200001) > 150000 || ($body['encoding'] ?? '') !== 'base64') {
                return ['kind' => 'unsupported'];
            }
            $text = base64_decode($body['content'] ?? '', true);
            if ($text === false || strlen($text) > 150000 || str_contains($text, "\0") || !mb_check_encoding($text, 'UTF-8')) {
                return ['kind' => 'unsupported'];
            }

            return ['kind' => 'file', 'text' => $text];
        });

        return response()->json($data)->header('Cache-Control', 'no-store');
    }

    private static function sensitive(string $name): bool
    {
        $name = strtolower($name);
        return (str_starts_with($name, '.env') && !in_array($name, ['.env.example', '.env.sample'], true))
            || in_array($name, ['id_rsa', 'id_ed25519'], true)
            || (bool) preg_match('/\.(pem|key|p12|pfx)\z/', $name);
    }
}
