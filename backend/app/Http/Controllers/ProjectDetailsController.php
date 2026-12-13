<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Support\AuditFilters;
use App\Support\ProjectAccess;
use App\Support\ProjectTracking as Tracking;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

class ProjectDetailsController extends Controller
{
    public function show(Project $project): JsonResponse
    {
        $rows = Tracking::movements($project);

        return response()->json([
            'project' => $project->load('customer'), 'milestones' => Tracking::milestones($project),
            'movements' => $rows, 'totals' => Tracking::totals($rows),
        ])->header('Cache-Control', 'no-store');
    }

    public function client(Request $request, int $project): JsonResponse
    {
        $user = $request->user();
        $own = ProjectAccess::allowed($user)->whereKey($project)
            ->firstOrFail(['id', 'name', 'status', 'start_date', 'delivery_date', 'technologies']);
        $code = ProjectAccess::repository($user, $project) !== null;
        if (in_array($user->role, ['colaborador', 'usuario'], true)) {
            return response()->json([
                'project' => $own, 'milestones' => Tracking::milestones($own), 'code' => $code,
            ])->header('Cache-Control', 'no-store');
        }
        $rows = Tracking::movements($own)->whereIn('kind', ['invoice', 'advance', 'payment'])->whereNull('voided_at')->values();

        return response()->json([
            'project' => $own, 'code' => $code,
            'milestones' => Tracking::milestones($own)->map(fn ($row) => Arr::only((array) $row,
                ['id', 'title', 'status', 'due_on', 'completed_on'])),
            'totals' => Arr::only(Tracking::totals($rows), ['invoiced', 'advances', 'payments', 'collected', 'balance', 'credit']),
            'movements' => $rows->map(fn ($row) => Arr::only((array) $row,
                ['id', 'kind', 'occurred_on', 'currency', 'original_cents', 'rate_units', 'mxn_cents'])),
        ])->header('Cache-Control', 'no-store');
    }

    public function audit(Request $request, Project $project): JsonResponse
    {
        $filters = AuditFilters::from($request);
        $events = $filters->events($project)->get()
            ->map(function ($row) {
                $row->before = $row->before === null ? null : json_decode($row->before, true, flags: JSON_THROW_ON_ERROR);
                $row->after = json_decode($row->after, true, flags: JSON_THROW_ON_ERROR);

                return $row;
            });

        $report = [
            'project' => ['id' => $project->id, 'name' => $project->name],
            'exported_at' => now()->toIso8601String(), 'events' => $events,
        ];
        if ($filters->values()) {
            $report['filters'] = $filters->values();
            $report['current_project_balance_mxn_cents'] = Tracking::totals(Tracking::movements($project))['balance'];
        }
        if ($request->boolean('include_options')) $report['filter_options'] = AuditFilters::options($project);

        return response()->json($report)->header('Cache-Control', 'no-store');
    }

    public function projects(): JsonResponse
    {
        return response()->json(Project::orderBy('name')->get(['id', 'name']));
    }
}
