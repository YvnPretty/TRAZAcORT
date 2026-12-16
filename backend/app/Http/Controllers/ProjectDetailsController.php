<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Support\AuditFilters;
use App\Support\ProjectAccess;
use App\Support\ProjectEconomics as Economics;
use App\Support\ProjectTracking as Tracking;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

class ProjectDetailsController extends Controller
{
    public function show(Project $project): JsonResponse
    {
        $rows = Tracking::movements($project);
        $totals = Tracking::totals($rows);
        $stages = Tracking::milestones($project)->each(function ($stage): void {
            $stage->labor = Economics::lines($stage->labor);
        });

        return response()->json([
            'project' => self::flags($project->load('customer')), 'milestones' => $stages,
            'ledger' => \App\Support\WorkLedger::for($project),
            'workers' => Economics::workers($project), 'economics' => Economics::summary($project, $rows, $totals),
            'movements' => $rows, 'totals' => $totals,
        ])->header('Cache-Control', 'no-store');
    }

    public function client(Request $request, int $project): JsonResponse
    {
        $user = $request->user();
        $own = ProjectAccess::allowed($user)->whereKey($project)
            ->firstOrFail(['id', 'name', 'status', 'start_date', 'delivery_date', 'technologies', 'demo_manager_id', 'delivery_manager_id']);
        $own = self::flags($own);
        $code = ProjectAccess::repository($user, $project) !== null;
        if (in_array($user->role, ['colaborador', 'usuario'], true)) {
            return response()->json([
                'project' => $own, 'member_id' => $user->id,
                'ledger' => \App\Support\WorkLedger::for($own, $user->id),
                'milestones' => Tracking::milestones($own)->when($own->delivery_manager_id !== null,
                    fn ($rows) => $rows->filter(fn ($stage) => (int) $stage->assignee_id === $user->id)->values())->each(function ($stage): void {
                    $stage->labor = array_map(fn ($line) => Arr::only($line, ['id', 'name', 'hours']), Economics::lines($stage->labor));
                }), 'code' => $code,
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

    private static function flags(Project $project): Project
    {
        if ($project->demo_manager_id !== null) {
            $project->setAttribute('is_demo', true);
        }

        if ($project->delivery_manager_id !== null) $project->setAttribute('automatic_work', true);

        return $project->makeHidden(['demo_manager_id', 'delivery_manager_id']);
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
        if ($request->boolean('include_options')) {
            $report['filter_options'] = AuditFilters::options($project);
        }

        return response()->json($report)->header('Cache-Control', 'no-store');
    }

    public function projects(Request $request): JsonResponse
    {
        return response()->json(ProjectAccess::allowed($request->user())->orderBy('name')->get(['id', 'name']));
    }
}
