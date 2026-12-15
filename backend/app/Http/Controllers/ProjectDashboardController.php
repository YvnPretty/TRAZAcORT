<?php

namespace App\Http\Controllers;

use App\Support\ProjectAccess;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class ProjectDashboardController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $projects = ProjectAccess::allowed($request->user())->whereNull('demo_manager_id')->orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")
            ->latest('updated_at')->get(['id', 'name', 'status', 'delivery_date', 'start_date', 'budget_cents', 'price_cents']);
        $ids = $projects->pluck('id');
        $money = DB::table('project_movements')->whereIn('project_id', $ids)->whereNull('voided_at')
            ->selectRaw('project_id, kind, SUM(mxn_cents) AS amount')
            ->groupBy('project_id', 'kind')->get()->groupBy('project_id');
        $milestones = DB::table('project_milestones')->whereIn('project_id', $ids)->where('status', '<>', 'cancelled')
            ->orderBy('due_on')->get(['project_id', 'title', 'status', 'due_on', 'completed_on']);
        $stages = $milestones->groupBy('project_id')->map(function ($rows) {
            return $rows->groupBy('status')->map->count();
        });
        $latestIds = DB::table('project_messages')->whereIn('project_id', $ids)
            ->selectRaw('MAX(id)')->groupBy('project_id');
        $latest = DB::table('project_messages')->whereIn('id', $latestIds)
            ->get(['project_id', 'author', 'visibility', 'created_at'])->keyBy('project_id');

        $today = Carbon::today()->toDateString();
        return response()->json($projects->map(function ($p) use ($money, $stages, $latest, $milestones, $today) {
            $amounts = ($money[$p->id] ?? collect())->pluck('amount', 'kind');
            $counts = $stages[$p->id] ?? collect();
            $invoiced = (int) ($amounts['invoice'] ?? 0);
            $collected = (int) ($amounts['advance'] ?? 0) + (int) ($amounts['payment'] ?? 0);
            $projectMilestones = $milestones->where('project_id', $p->id);
            $next = $projectMilestones
                ->whereNotIn('status', ['completed', 'cancelled'])
                ->whereNotNull('due_on')
                ->filter(fn ($milestone) => $milestone->due_on >= $today)
                ->sortBy('due_on')
                ->first();
            $overdueMilestone = $projectMilestones
                ->whereNotIn('status', ['completed', 'cancelled'])
                ->whereNotNull('due_on')
                ->filter(fn ($milestone) => $milestone->due_on < $today)
                ->sortBy('due_on')
                ->first();
            $projectOverdue = in_array($p->status, ['planning', 'active', 'paused'], true)
                && (
                    ($p->delivery_date !== null && $p->delivery_date->toDateString() < $today)
                    || $overdueMilestone !== null
                );

            $cost = (int) ($amounts['cost'] ?? 0) + (int) ($amounts['surcharge'] ?? 0);

            return [
                'over_budget' => $p->budget_cents !== null && $cost > $p->budget_cents,
                'profit' => $p->price_cents === null ? null : $p->price_cents - $cost,
                'id' => $p->id, 'name' => $p->name, 'status' => $p->status,
                'completed' => (int) ($counts['completed'] ?? 0), 'stages' => (int) $counts->sum(),
                'cost' => $cost,
                'invoiced' => $invoiced, 'collected' => $collected,
                'balance' => max(0, $invoiced - $collected), 'latest' => $latest[$p->id] ?? null,
                'delivery_date' => $p->delivery_date?->toDateString(),
                'next_delivery' => $next ? [
                    'title' => $next->title,
                    'due_on' => $next->due_on,
                    'status' => $next->status,
                ] : null,
                'overdue' => $projectOverdue,
            ];
        }))->header('Cache-Control', 'no-store');
    }

    public function calendar(Request $request): JsonResponse
    {
        $projects = ProjectAccess::allowed($request->user())->with('customer')->get([
            'id', 'customer_id', 'name', 'responsible', 'delivery_date', 'status',
        ]);
        $milestones = DB::table('project_milestones')
            ->whereIn('project_id', $projects->pluck('id'))
            ->whereNotNull('due_on')
            ->where('status', '<>', 'cancelled')
            ->get(['id', 'project_id', 'title', 'status', 'due_on', 'completed_on']);

        $entries = collect();
        foreach ($projects as $project) {
            if ($project->delivery_date) {
                $entries->push([
                    'id' => 'project-'.$project->id,
                    'type' => 'project',
                    'title' => $project->name,
                    'date' => $project->delivery_date->toDateString(),
                    'project_id' => $project->id,
                    'project_name' => $project->name,
                    'customer_name' => $project->customer?->name,
                    'responsible' => $project->responsible ?: 'Sin asignar',
                    'status' => $project->status,
                ]);
            }
            foreach ($milestones->where('project_id', $project->id) as $milestone) {
                $entries->push([
                    'id' => 'milestone-'.$milestone->id,
                    'type' => 'milestone',
                    'title' => $milestone->title,
                    'date' => $milestone->due_on,
                    'project_id' => $project->id,
                    'project_name' => $project->name,
                    'customer_name' => $project->customer?->name,
                    'responsible' => $project->responsible ?: 'Sin asignar',
                    'status' => $milestone->status,
                ]);
            }
        }

        return response()->json([
            'entries' => $entries->sortBy('date')->values(),
            'responsibles' => $entries->pluck('responsible')->filter()->unique()->sort()->values(),
        ])->header('Cache-Control', 'no-store');
    }
}
