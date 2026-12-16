<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Support\ProjectAccess;
use App\Support\ProjectEconomics as Economics;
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
            'workers' => ['sometimes', 'array', 'max:200'],
            'workers.*.id' => ['required', 'integer', 'distinct', 'min:1'],
            'workers.*.hours' => ['required', 'integer', 'min:1', 'max:100000'],
            'assignee_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'revision' => ['sometimes', 'integer', 'min:0'],
            'title' => ['required', 'string', 'max:120'],
            'status' => ['required', Rule::in(['planning', 'active', 'paused', 'completed', 'cancelled'])],
            'due_on' => ['nullable', 'date_format:Y-m-d'],
            'completed_on' => [Rule::excludeIf($request->input('status') !== 'completed'), 'required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'worked_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'work_note' => ['nullable', 'string', 'max:300'],
            'planned_hours' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'actual_hours' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ]);
        $row = array_intersect_key($data, array_flip(Tracking::MILESTONE_FIELDS)) + [
            'due_on' => null, 'completed_on' => null, 'planned_hours' => null, 'actual_hours' => null,
        ];

        $result = DB::transaction(function () use ($request, $project, $milestone, $row, $data) {
            Project::lockForUpdate()->findOrFail($project->id);
            ProjectAccess::verify($request->user(), $project->id);
            $log = array_intersect_key($data, array_flip(['worked_on', 'work_note']));
            $staff = in_array($request->user()->role, ['usuario', 'colaborador'], true);
            abort_if($staff && $project->delivery_manager_id !== null && $milestone === null, 403,
                'En este proyecto el plan de trabajo asigna las etapas.');
            if (array_key_exists('assignee_id', $data)) {
                abort_unless($project->demo_manager_id !== null && in_array($request->user()->role, ['gestor', 'administrador'], true), 403);
                $assignee = $data['assignee_id'];
                abort_unless($assignee === null || Economics::workers($project)->contains(fn ($worker) => $worker->id === (int) $assignee),
                    422, 'Asigna la etapa a un integrante activo del proyecto.');
                $row['assignee_id'] = $assignee;
            }
            $table = DB::table('project_milestones')->where('project_id', $project->id);
            if ($milestone !== null) {
                $query = $table->where('id', $milestone);
                $before = $query->lockForUpdate()->first();
                abort_unless($before, 404);
                if ($project->delivery_manager_id !== null && $before->assignee_id !== null) {
                    abort_if($staff && (int) $before->assignee_id !== $request->user()->id, 403);
                    $row['planned_hours'] = $before->planned_hours;
                    if ($staff) {
                        abort_if($row['status'] === 'cancelled', 403, 'El equipo puede reportar el avance, no cancelar la tarea.');
                        $row['title'] = $before->title;
                        $row['due_on'] = $before->due_on;
                    }
                } elseif ($staff && $project->delivery_manager_id !== null) {
                    abort(403, 'Esta etapa no te fue asignada.');
                }
                abort_if((int) ($data['revision'] ?? 0) !== $before->revision, 409,
                    'La etapa cambió. Actualiza la ficha antes de guardar.');
                $row['revision'] = $before->revision + 1;
                $row['labor'] = Economics::capture($project, $request->user(), $data, $before);
                $changed = Economics::lines($before->labor) != Economics::lines($row['labor']) || $before->title !== $row['title'] || $row['status'] === 'cancelled';
                foreach (['planned_hours', 'actual_hours'] as $field) {
                    $row[$field] = $row[$field] === null ? null : (int) $row[$field];
                    $changed = $changed || $row[$field] !== $before->$field;
                }
                if ($changed && $before->hours_decision !== null) {
                    Economics::reverse($project, $request->user(), $milestone);
                    $row += ['hours_decision' => null, 'reviewer' => null, 'review_reason' => null, 'reviewed_at' => null];
                    Tracking::event($project, $request->user(), 'hours.reset', $row + ['id' => $milestone], (array) $before);
                }
                $query->update($row + ['updated_at' => now()]);
                Tracking::event($project, $request->user(), 'milestone.updated',
                    $log + $row + ['id' => $milestone], (array) $before);

                return $row + ['id' => $milestone];
            }
            $row['labor'] = Economics::capture($project, $request->user(), $data, null);
            $id = DB::table('project_milestones')->insertGetId($row + [
                'project_id' => $project->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $result = $row + ['id' => $id, 'revision' => 0];
            Tracking::event($project, $request->user(), 'milestone.created', $log + $result);

            return $result;
        });

        unset($result['labor']);

        return response()->json($result, $milestone === null ? 201 : 200);
    }
}
