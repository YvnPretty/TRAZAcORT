<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Support\ProjectAccess;
use App\Support\GitHubCommitFeed;
use App\Support\ProjectTracking as Tracking;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProjectRepositoryController extends Controller
{
    public function show(Request $request, Project $project): JsonResponse
    {
        $linked = ProjectAccess::repository($request->user(), $project->id);
        if ($request->user()->role === 'cliente') abort_unless($linked, 404);

        return response()->json(['link' => $linked])->header('Cache-Control', 'no-store');
    }

    public function commits(Request $request, Project $project): JsonResponse
    {
        $linked = ProjectAccess::repository($request->user(), $project->id);
        abort_unless($linked, 404, 'El proyecto no tiene un repositorio vinculado.');

        return response()->json(GitHubCommitFeed::load($linked->repository, $linked->branch))
            ->header('Cache-Control', 'no-store');
    }

    public function update(Request $request, Project $project): JsonResponse
    {
        $data = $request->validate([
            'repository' => ['required', 'string', 'max:165'],
            'branch' => ['required', 'string', 'max:100', 'regex:/\A[A-Za-z0-9_][A-Za-z0-9._\/-]*\z/'],
            'client_visible' => ['sometimes', 'boolean'],
        ]);
        if (!preg_match('~\A(?:https://github\.com/)?([A-Za-z0-9][A-Za-z0-9-]{0,38})/([A-Za-z0-9_][A-Za-z0-9_.-]{0,99})/?\z~i',
            trim($data['repository']), $parts)) {
            throw ValidationException::withMessages(['repository' => 'Usa una URL de GitHub o el formato propietario/repositorio.']);
        }
        $repo = $parts[1].'/'.preg_replace('/\.git\z/i', '', $parts[2]);
        $branch = $data['branch'];
        GitHubCommitFeed::load($repo, $branch);
        $link = ['repository' => $repo, 'branch' => $branch, 'client_visible' => $request->boolean('client_visible')];

        DB::transaction(function () use ($project, $request, $link) {
            Project::query()->lockForUpdate()->findOrFail($project->id);
            $query = DB::table('project_repositories')->where('project_id', $project->id);
            $prior = $query->first(['repository', 'branch', 'client_visible']);
            if ($prior) $prior->client_visible = (bool) $prior->client_visible;
            if ($prior && (array) $prior === $link) {
                return;
            }
            if ($prior) {
                $query->update($link + ['updated_at' => now()]);
            } else {
                DB::table('project_repositories')->insert($link + [
                    'project_id' => $project->id, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            Tracking::event($project, $request->user(), 'repository.linked', $link, $prior ? (array) $prior : null);
        });

        return response()->json(['link' => $link]);
    }
}
