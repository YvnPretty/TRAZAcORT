<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Support\ProjectTracking as Tracking;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

final class ProjectBudgetVersionController extends Controller
{
    public function index(Project $project): JsonResponse
    {
        $versions = $this->versions($project)->orderByDesc('number')
            ->get(['id', 'number', 'label', 'actor', 'created_at', 'totals'])
            ->map(fn ($row) => $this->decoded($row));

        return response()->json($versions)->header('Cache-Control', 'no-store');
    }

    public function show(Project $project, int $budgetVersion): JsonResponse
    {
        $version = $this->versions($project)->where('id', $budgetVersion)->first(
            ['id', 'number', 'label', 'note', 'actor', 'created_at', 'totals', 'items']
        );
        abort_unless($version, 404);

        return response()->json($this->decoded($version))->header('Cache-Control', 'no-store');
    }

    public function store(Request $request, Project $project): JsonResponse
    {
        abort_if($project->demo_manager_id !== null, 409, 'Este proyecto de prueba no registra movimientos financieros.');

        $data = $request->validate([
            'label' => ['required', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:300'],
        ]);
        $version = DB::transaction(function () use ($request, $project, $data) {
            Project::query()->lockForUpdate()->findOrFail($project->id);
            $versions = $this->versions($project);
            $rows = Tracking::movements($project)->whereNull('voided_at')->whereIn('kind', ['cost', 'surcharge']);
            $totals = Arr::only(Tracking::totals($rows), ['cost', 'surcharges', 'total_cost']);
            $items = $rows->map(fn ($row) => Arr::only((array) $row, [
                'id', 'kind', 'concept', 'occurred_on', 'currency', 'original_cents',
                'rate_units', 'mxn_cents', 'percent_units', 'base_cents',
            ]))->values();
            $row = [
                'label' => $data['label'], 'note' => $data['note'] ?? null,
                'number' => (int) $versions->max('number') + 1,
                'actor' => $request->user()->name, 'created_at' => now(),
            ];
            $row['id'] = $versions->insertGetId($row + [
                'project_id' => $project->id, 'user_id' => $request->user()->id,
                'totals' => json_encode($totals, JSON_THROW_ON_ERROR),
                'items' => json_encode($items, JSON_THROW_ON_ERROR),
            ]);
            Tracking::event($project, $request->user(), 'budget.version_saved', $row + ['totals' => $totals]);

            return $row + ['totals' => $totals, 'items' => $items];
        }, 3);

        return response()->json($version, 201)->header('Cache-Control', 'no-store');
    }

    private function decoded(object $row): object
    {
        $row->totals = json_decode($row->totals, true, flags: JSON_THROW_ON_ERROR);
        if (isset($row->items)) $row->items = json_decode($row->items, true, flags: JSON_THROW_ON_ERROR);

        return $row;
    }

    private function versions(Project $project): Builder
    {
        return DB::table('project_budget_versions')->where('project_id', $project->id);
    }
}
