<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Support\BudgetComparisonCsv;
use App\Support\ProjectTracking;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ProjectBudgetComparisonController
{
    public function __invoke(Request $request, Project $project, string $budgetVersion): StreamedResponse
    {
        $against = $request->query('against');
        Validator::make(['against' => $against, 'base' => $budgetVersion], [
            'against' => $against === 'current' ? ['required', 'in:current'] : ['required', 'integer', 'min:1'],
            'base' => ['required', 'integer', 'min:1'],
        ])->validate();
        $query = DB::table('project_budget_versions')->where('project_id', $project->id);
        $base = (clone $query)->where('id', $budgetVersion)->first();
        abort_unless($base, 404);
        if ($against === 'current') {
            $target = (object) [
                'label' => 'Presupuesto actual',
                'totals' => ProjectTracking::totals(ProjectTracking::movements($project)),
            ];
        } else {
            abort_if((int) $against === (int) $budgetVersion, 422, 'Selecciona dos versiones distintas.');
            $target = (clone $query)->where('id', (int) $against)->first();
            abort_unless($target, 404);
            $target->totals = json_decode($target->totals, true, flags: JSON_THROW_ON_ERROR);
        }
        $base->totals = json_decode($base->totals, true, flags: JSON_THROW_ON_ERROR);
        $suffix = isset($target->number) ? 'v'.$target->number : 'actual';

        return response()->streamDownload(
            static fn () => BudgetComparisonCsv::write($project, $base, $target),
            "TrazaCost-presupuesto-{$project->id}-v{$base->number}-$suffix.csv",
            ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff'],
        );
    }
}
