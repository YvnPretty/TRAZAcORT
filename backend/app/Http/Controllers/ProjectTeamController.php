<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\User;
use App\Support\ProjectTracking as Tracking;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ProjectTeamController extends Controller
{
    public function index(Project $project): JsonResponse
    {
        $users = User::whereIn('role', ['colaborador', 'usuario'])->where('active', true)->orderBy('name')
            ->get(['id', 'name', 'email']);
        $members = DB::table('project_members')->where('project_id', $project->id)->pluck('user_id');

        return response()->json(['candidates' => $users, 'members' => $members])
            ->header('Cache-Control', 'no-store');
    }

    public function store(Request $request, Project $project): JsonResponse
    {
        abort_if($project->delivery_manager_id !== null, 409, 'El equipo se define desde el plan de trabajo de la solicitud.');
        $data = $request->validate(['user_id' => ['required', 'integer',
            Rule::exists('users', 'id')->whereIn('role', ['colaborador', 'usuario'])->where('active', true),
        ]]);
        DB::transaction(function () use ($request, $project, $data) {
            if (DB::table('project_members')->insertOrIgnore([
                'project_id' => $project->id, 'user_id' => $data['user_id'], 'created_at' => now(),
            ])) {
                Tracking::event($project, $request->user(), 'team.assigned', $data);
            }
        });

        return $this->index($project);
    }

    public function destroy(Request $request, Project $project, int $member): JsonResponse
    {
        abort_if($project->delivery_manager_id !== null, 409, 'El equipo se define desde el plan de trabajo de la solicitud.');
        DB::transaction(function () use ($request, $project, $member) {
            $count = DB::table('project_members')->where('project_id', $project->id)->where('user_id', $member)->delete();
            if ($count) {
                Tracking::event($project, $request->user(), 'team.removed', ['user_id' => $member]);
            }
        });

        return $this->index($project);
    }
}
