<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Support\ConnectedGitHub as GitHub;
use App\Support\ProjectAccess;
use App\Support\ProjectTracking as Tracking;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RepositoryPickerController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $page = $request->validate(['page' => ['nullable', 'integer', 'min:1', 'max:30']])['page'] ?? 1;
        $connection = GitHub::connection($request->user()->id);
        $base = ['ready' => GitHub::ready(), 'login' => $connection?->login, 'repos' => [], 'more' => false];
        if (!$connection) return response()->json($base)->header('Cache-Control', 'no-store');

        try {
            $result = GitHub::api(GitHub::token($connection))->get('/user/repos', [
                'visibility' => 'public', 'affiliation' => 'owner,collaborator,organization_member',
                'sort' => 'updated', 'per_page' => 75, 'page' => $page,
            ]);
        } catch (ConnectionException) {
            abort(502, 'No se pudieron consultar tus repositorios.');
        }
        abort_if($result->status() === 401, 409, 'La conexión venció. Desvincula la cuenta y vuelve a conectarla.');
        abort_unless($result->successful() && is_array($result->json()), 502, 'GitHub no devolvió tus repositorios.');
        $repos = collect($result->json())->filter(fn ($repo) => GitHub::selectable($repo, (int) $connection->github_id))
            ->map(fn ($repo) => [
                'id' => $repo['id'], 'name' => $repo['full_name'], 'branch' => $repo['default_branch'],
            ])->values();

        return response()->json(array_replace($base, ['repos' => $repos, 'more' => count($result->json()) === 75]))
            ->header('Cache-Control', 'no-store');
    }

    public function select(Request $request, Project $project): JsonResponse
    {
        ProjectAccess::verify($request->user(), $project->id);
        $data = $request->validate(['repository_id' => ['required', 'integer', 'min:1']]);
        $connection = GitHub::connection($request->user()->id);
        abort_unless($connection, 409, 'Primero conecta tu cuenta de GitHub.');
        try {
            $result = GitHub::api(GitHub::token($connection))->get('/repositories/'.(int) $data['repository_id']);
        } catch (ConnectionException) {
            abort(502, 'No se pudo comprobar el repositorio en GitHub.');
        }
        abort_unless($result->successful() && is_array($result->json())
            && GitHub::selectable($result->json(), (int) $connection->github_id), 422,
            'Elige un repositorio público propio o al que tengas permiso de escritura en GitHub.');
        $repo = ['repository' => $result->json('full_name'), 'branch' => $result->json('default_branch')];
        abort_unless(is_string($repo['repository']) && is_string($repo['branch']), 502, 'No se pudo leer la rama.');
        if (!in_array($request->user()->role, ['colaborador', 'usuario'], true)) {
            $request->merge($repo + ['client_visible' => false]);

            return app(ProjectRepositoryController::class)->update($request, $project);
        }
        DB::transaction(function () use ($request, $project, $repo) {
            $key = ['project_id' => $project->id, 'user_id' => $request->user()->id, 'repository' => $repo['repository']];
            $found = DB::table('project_repository_proposals')->where($key)->first();
            if ($found && $found->branch === $repo['branch']) return;
            if ($found) {
                DB::table('project_repository_proposals')->where('id', $found->id)->update(['branch' => $repo['branch'], 'updated_at' => now()]);
            } else {
                DB::table('project_repository_proposals')->insert($key + $repo + ['created_at' => now(), 'updated_at' => now()]);
            }
            Tracking::event($project, $request->user(), 'repository.proposed', $repo);
        });

        return response()->json(['proposed' => true]);
    }
}
