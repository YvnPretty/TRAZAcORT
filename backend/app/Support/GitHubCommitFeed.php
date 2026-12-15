<?php

namespace App\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

final class GitHubCommitFeed
{
    public static function load(string $repository, string $branch): array
    {
        $key = 'github-commits:'.hash('sha256', strtolower($repository)."\n".$branch);

        return Cache::remember($key, 75, function () use ($repository, $branch) {
            try {
                $response = Http::withHeaders([
                    'Accept' => 'application/vnd.github+json',
                    'X-GitHub-Api-Version' => '2022-11-28',
                    'User-Agent' => 'TrazaCost-Project-Commits',
                ])->withOptions(['allow_redirects' => false])->connectTimeout(4)->timeout(8)
                    ->retry(2, 200, static fn (\Throwable $error): bool => $error instanceof ConnectionException, throw: false)
                    ->get('https://api.github.com/repos/'.$repository.'/commits', ['sha' => $branch, 'per_page' => 12]);
            } catch (ConnectionException) {
                abort(502, 'No fue posible conectar con GitHub. Vuelve a intentar.');
            }
            if (in_array($response->status(), [403, 429], true)) {
                return PublicGitRepository::commits($repository, $branch);
            }
            if (in_array($response->status(), [404, 422, 301], true)) {
                throw ValidationException::withMessages([
                    'repository' => 'No se encontró el repositorio público o la rama. Revisa ambos datos.',
                ]);
            }
            $items = $response->status() === 409 ? [] : $response->json();
            abort_if(($response->status() !== 409 && ! $response->successful()) || ! is_array($items) || ! array_is_list($items),
                502, 'GitHub no devolvió una lista válida de commits.');

            $mapped = [];
            foreach ($items as $item) {
                $sha = data_get($item, 'sha');
                if (! is_string($sha) || ! preg_match('/\A[a-f0-9]{40}\z/i', $sha)) {
                    continue;
                }
                $author = data_get($item, 'commit.author.name');
                $title = strtok((string) data_get($item, 'commit.message'), "\r\n");
                $mapped[] = [
                    'sha' => $sha, 'title' => $title ?: 'Commit sin título',
                    'author' => $author ?: 'Autor no indicado',
                    'github_login' => data_get($item, 'author.login'),
                    'date' => data_get($item, 'commit.author.date'),
                    'url' => 'https://github.com/'.$repository.'/commit/'.$sha,
                ];
            }

            return ['commits' => $mapped, 'checked_at' => now()->toIso8601String()];
        });
    }
}
