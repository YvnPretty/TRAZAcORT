<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Support\ProjectTracking as Tracking;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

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
        $customer = $request->user()->customer_id;
        abort_if($customer === null, 404);
        $own = Project::whereKey($project)->where('customer_id', $customer)
            ->whereHas('customer', fn ($q) => $q->where('active', true))
            ->firstOrFail(['id', 'name', 'status', 'start_date', 'delivery_date', 'technologies']);
        $rows = Tracking::movements($own)->whereIn('kind', ['invoice', 'advance', 'payment'])->whereNull('voided_at')->values();

        return response()->json([
            'project' => $own,
            'milestones' => Tracking::milestones($own)->map(fn ($row) => Arr::only((array) $row,
                ['id', 'title', 'status', 'due_on', 'completed_on'])),
            'totals' => Arr::only(Tracking::totals($rows), ['invoiced', 'advances', 'payments', 'collected', 'balance', 'credit']),
            'movements' => $rows->map(fn ($row) => Arr::only((array) $row,
                ['id', 'kind', 'occurred_on', 'currency', 'original_cents', 'rate_units', 'mxn_cents'])),
        ])->header('Cache-Control', 'no-store');
    }

    public function audit(Project $project): JsonResponse
    {
        $events = DB::table('project_events')->where('project_id', $project->id)->orderByDesc('id')->get()
            ->map(function ($row) {
                $row->before = $row->before === null ? null : json_decode($row->before, true, flags: JSON_THROW_ON_ERROR);
                $row->after = json_decode($row->after, true, flags: JSON_THROW_ON_ERROR);

                return $row;
            });

        return response()->json([
            'project' => ['id' => $project->id, 'name' => $project->name],
            'exported_at' => now()->toIso8601String(), 'events' => $events,
        ])->header('Cache-Control', 'no-store');
    }

    public function projects(): JsonResponse
    {
        return response()->json(Project::orderBy('name')->get(['id', 'name']));
    }
}
