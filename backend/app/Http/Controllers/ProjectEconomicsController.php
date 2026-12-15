<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Support\ProjectTracking as Tracking;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ProjectEconomicsController extends Controller
{
    public function plan(Request $request, Project $project): JsonResponse
    {
        abort_if($project->demo_manager_id !== null, 409, 'Este proyecto de prueba no registra movimientos financieros.');

        $amount = ['required', 'numeric', 'regex:/^\d{1,10}(?:\.\d{1,2})?$/D'];
        $data = $request->validate(['price' => $amount, 'budget' => $amount, 'revision' => ['required', 'integer', 'min:0']]);
        DB::transaction(function () use ($project, $data, $request): void {
            $current = Project::lockForUpdate()->findOrFail($project->id);
            abort_if($current->finance_revision !== (int) $data['revision'], 409, 'El plan cambió. Reabre el proyecto para ver la última versión.');
            $changes = ['price_cents' => Tracking::scaled($data['price'], 2), 'budget_cents' => Tracking::scaled($data['budget'], 2),
                'finance_revision' => $current->finance_revision + 1];
            $before = $current->only(array_keys($changes));
            $current->forceFill($changes)->save();
            Tracking::event($current, $request->user(), 'plan.updated', $changes, $before);
        });

        return response()->json(['saved' => true]);
    }

    public function rate(Request $request, Project $project, int $member): JsonResponse
    {
        abort_if($project->demo_manager_id !== null, 409, 'Este proyecto de prueba no registra movimientos financieros.');

        $data = $request->validate(['rate' => ['required', 'numeric', 'gt:0', 'regex:/^\d{1,6}(?:\.\d{1,2})?$/D'],
            'specialty' => ['required', 'string', 'max:80'], 'previous' => ['present', 'nullable', 'integer']]);
        DB::transaction(function () use ($project, $member, $data, $request): void {
            Project::lockForUpdate()->findOrFail($project->id);
            $query = DB::table('project_members')->where('project_id', $project->id)->where('user_id', $member);
            $before = $query->lockForUpdate()->first();
            abort_unless($before, 404);
            abort_if((string) $before->hourly_cents !== (string) $data['previous'], 409, 'La tarifa cambió. Reabre el proyecto para actualizarla.');
            $changes = ['hourly_cents' => Tracking::scaled($data['rate'], 2), 'specialty' => $data['specialty']];
            $query->update($changes);
            Tracking::event($project, $request->user(), 'team.rate', $changes + ['user_id' => $member], (array) $before);
        });

        return response()->json(['saved' => true]);
    }
}
