<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\User;
use App\Support\ProjectTracking;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ProjectManagerController extends Controller
{
    public function __invoke(Request $request, Project $project): JsonResponse
    {
        $data = $request->validate(['manager_id' => ['present', 'nullable', 'integer',
            Rule::exists('users', 'id')->where('role', 'gestor')->where('active', true),
        ]]);
        DB::transaction(function () use ($request, $project, $data): void {
            $locked = Project::whereKey($project->id)->lockForUpdate()->firstOrFail();
            $previous = $locked->manager_id;
            $next = $data['manager_id'] === null ? null : (int) $data['manager_id'];
            if ($previous === $next) return;
            $locked->manager_id = $next;
            if ($next !== null) $locked->responsible = User::findOrFail($next)->name;
            $locked->save();
            ProjectTracking::event($locked, $request->user(), 'manager.changed', ['manager_id' => $next],
                ['manager_id' => $previous]);
        });

        return response()->json($project->fresh()->only('id', 'manager_id', 'responsible'));
    }
}
