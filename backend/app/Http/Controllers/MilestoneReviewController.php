<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Support\ProjectEconomics as Economics;
use App\Support\ProjectTracking;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class MilestoneReviewController extends Controller
{
    public function __invoke(Request $request, Project $project, int $milestone): JsonResponse
    {
        abort_if($project->demo_manager_id !== null, 409, 'Este proyecto de prueba no registra movimientos financieros.');

        $data = $request->validate([
            'revision' => ['required', 'integer', 'min:0'],
            'decision' => ['required', Rule::in(['approved', 'returned'])],
            'reason' => ['exclude_unless:decision,returned', 'required', 'string', 'max:500'],
        ], ['reason.required' => 'Indica qué se debe corregir.', 'reason.max' => 'Usa hasta 500 caracteres.']);

        return DB::transaction(function () use ($project, $milestone, $request, $data): JsonResponse {
            Project::lockForUpdate()->findOrFail($project->id);
            $query = DB::table('project_milestones')->where('project_id', $project->id)->where('id', $milestone);
            $before = $query->lockForUpdate()->first();
            abort_unless($before, 404);
            abort_if($before->revision !== (int) $data['revision'] || $before->hours_decision !== null,
                409, 'La etapa cambió o ya fue revisada. Actualiza la ficha para continuar.');
            abort_if($before->status === 'cancelled' || $before->actual_hours === null,
                422, 'Solo se revisan etapas no canceladas con horas reales registradas.');

            if ($data['decision'] === 'approved') {
                Economics::post($project, $request->user(), $before);
            }
            $changes = [
                'hours_decision' => $data['decision'],
                'review_reason' => $data['reason'] ?? null,
                'reviewer' => $request->user()->name,
                'reviewed_at' => now()->toDateTimeString(),
                'revision' => $before->revision + 1,
            ];
            $query->update($changes + ['updated_at' => now()]);
            $after = $changes + (array) $before;
            ProjectTracking::event($project, $request->user(), 'hours.'.$data['decision'], $after, (array) $before);

            return response()->json($changes);
        });
    }
}
