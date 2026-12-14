<?php

namespace App\Http\Controllers;

use App\Support\ProjectAccess;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class ProjectDashboardController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $projects = ProjectAccess::allowed($request->user())->orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")
            ->latest('updated_at')->limit(8)->get(['id', 'name', 'status']);
        $ids = $projects->pluck('id');
        $money = DB::table('project_movements')->whereIn('project_id', $ids)->whereNull('voided_at')
            ->selectRaw('project_id, kind, SUM(mxn_cents) AS amount')
            ->groupBy('project_id', 'kind')->get()->groupBy('project_id');
        $stages = DB::table('project_milestones')->whereIn('project_id', $ids)->where('status', '<>', 'cancelled')
            ->selectRaw('project_id, status, COUNT(*) AS amount')
            ->groupBy('project_id', 'status')->get()->groupBy('project_id');
        $latestIds = DB::table('project_messages')->whereIn('project_id', $ids)
            ->selectRaw('MAX(id)')->groupBy('project_id');
        $latest = DB::table('project_messages')->whereIn('id', $latestIds)
            ->get(['project_id', 'author', 'visibility', 'created_at'])->keyBy('project_id');

        return response()->json($projects->map(function ($p) use ($money, $stages, $latest) {
            $amounts = ($money[$p->id] ?? collect())->pluck('amount', 'kind');
            $counts = ($stages[$p->id] ?? collect())->pluck('amount', 'status');
            $invoiced = (int) ($amounts['invoice'] ?? 0);
            $collected = (int) ($amounts['advance'] ?? 0) + (int) ($amounts['payment'] ?? 0);

            return [
                'id' => $p->id, 'name' => $p->name, 'status' => $p->status,
                'completed' => (int) ($counts['completed'] ?? 0), 'stages' => (int) $counts->sum(),
                'cost' => (int) ($amounts['cost'] ?? 0) + (int) ($amounts['surcharge'] ?? 0),
                'invoiced' => $invoiced, 'collected' => $collected,
                'balance' => max(0, $invoiced - $collected), 'latest' => $latest[$p->id] ?? null,
            ];
        }))->header('Cache-Control', 'no-store');
    }
}
