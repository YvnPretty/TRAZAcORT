<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Support\ProjectAccess;
use App\Support\ProjectTracking as Tracking;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ProjectMilestoneController extends Controller
{
    public function save(Request $request, Project $project, ?int $milestone = null): JsonResponse
    {
        ProjectAccess::verify($request->user(), $project->id);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'status' => ['required', Rule::in(['planning', 'active', 'paused', 'completed', 'cancelled'])],
            'due_on' => ['nullable', 'date_format:Y-m-d'],
            'completed_on' => [Rule::excludeIf($request->input('status') !== 'completed'), 'required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'planned_hours' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'actual_hours' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ]);
        $row = array_intersect_key($data, array_flip(Tracking::MILESTONE_FIELDS)) + [
            'due_on' => null, 'completed_on' => null, 'planned_hours' => null, 'actual_hours' => null,
        ];

        $result = DB::transaction(function () use ($request, $project, $milestone, $row) {
            $table = DB::table('project_milestones')->where('project_id', $project->id);
            if ($milestone !== null) {
                $query = $table->where('id', $milestone);
                $before = $query->lockForUpdate()->first();
                abort_unless($before, 404);
                $query->update($row + ['updated_at' => now()]);
                Tracking::event($project, $request->user(), 'milestone.updated',
                    $row + ['id' => $milestone], (array) $before);

                return $row + ['id' => $milestone];
            }
            $id = DB::table('project_milestones')->insertGetId($row + [
                'project_id' => $project->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $result = $row + ['id' => $id];
            Tracking::event($project, $request->user(), 'milestone.created', $result);

            return $result;
        });

        return response()->json($result, $milestone === null ? 201 : 200);
    }
}
