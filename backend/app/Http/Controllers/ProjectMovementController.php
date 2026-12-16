<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Support\PaymentCurrency;
use App\Support\ProjectTracking as Tracking;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProjectMovementController extends Controller
{
    public function store(Request $request, Project $project): JsonResponse
    {
        abort_if($project->demo_manager_id !== null, 409, 'Este proyecto de prueba no registra movimientos financieros.');

        $extra = $request->input('kind') === 'surcharge';
        $mxn = $request->input('currency') === 'MXN';
        $data = $request->validate([
            'kind' => ['required', Rule::in(['cost', 'invoice', 'advance', 'payment', 'surcharge'])],
            'technology' => [Rule::excludeIf($request->input('kind') !== 'cost'), 'nullable', 'string', 'max:80'],
            'concept' => ['required', 'string', 'max:180'],
            'occurred_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'currency' => [Rule::excludeIf($extra), 'required', Rule::in(PaymentCurrency::CODES)],
            'amount' => [Rule::excludeIf($extra), 'required', 'regex:/^\d{1,7}(?:\.\d{1,2})?$/D', 'numeric', 'gt:0'],
            'exchange_rate' => [Rule::excludeIf($extra || $mxn), 'required', 'regex:/^\d{1,3}(?:\.\d{1,6})?$/D', 'numeric', 'gt:0'],
            'percent' => [Rule::excludeIf(! $extra), 'required', 'regex:/^\d{1,3}(?:\.\d{1,2})?$/D', 'numeric', 'gt:0', 'max:100'],
        ]);

        $movement = DB::transaction(function () use ($request, $project, $data, $extra, $mxn) {
            Project::query()->lockForUpdate()->findOrFail($project->id);
            if (in_array($data['kind'], ['advance', 'payment'], true)) {
                $open = DB::table('gateway_payments as g')->join('project_requests as r', 'r.id', '=', 'g.request_id')
                    ->where('r.project_id', $project->id)->where('g.mode', 'live')->whereIn('g.status', ['open', 'creating'])->exists();
                abort_if($open, 409, 'Hay un cobro Stripe abierto. Verifica su estado antes de registrar otro movimiento.');
            }
            $base = $extra ? Tracking::totals(Tracking::movements($project))['cost'] : null;
            $percent = $extra ? Tracking::scaled($data['percent'], 2) : null;
            $rate = $extra || $mxn ? Tracking::RATE_SCALE : Tracking::scaled($data['exchange_rate'], 6);
            $original = $extra ? Tracking::round($base * $percent, 10000) : Tracking::scaled($data['amount'], 2);
            $converted = $rate === Tracking::RATE_SCALE ? $original : Tracking::round($original * $rate, Tracking::RATE_SCALE);

            if ($converted < 1) {
                throw ValidationException::withMessages([$extra ? 'percent' : 'amount' => 'El movimiento debe equivaler al menos a un centavo MXN.']);
            }

            $row = [
                'project_id' => $project->id, 'user_id' => $request->user()->id,
                'kind' => $data['kind'], 'technology' => $data['technology'] ?? null, 'concept' => $data['concept'], 'occurred_on' => $data['occurred_on'],
                'currency' => $extra ? 'MXN' : $data['currency'], 'original_cents' => $original,
                'rate_units' => $rate, 'mxn_cents' => $converted, 'percent_units' => $percent, 'base_cents' => $base,
                'created_at' => now(),
            ];
            $row['id'] = DB::table('project_movements')->insertGetId($row);
            Tracking::event($project, $request->user(), 'movement.created', $row);

            return $row;
        });

        return response()->json($movement, 201);
    }

    public function cancel(Request $request, Project $project, int $movement): JsonResponse
    {
        abort_if($project->demo_manager_id !== null, 409, 'Este proyecto de prueba no registra movimientos financieros.');

        $data = $request->validate(['reason' => ['required', 'string', 'max:180']]);
        DB::transaction(function () use ($request, $project, $movement, $data) {
            Project::query()->lockForUpdate()->findOrFail($project->id);
            $query = DB::table('project_movements')->where('project_id', $project->id)->where('id', $movement);
            $row = $query->first();
            abort_unless($row, 404);
            abort_if($row->gateway_payment_id !== null, 422, 'Actualiza este cobro en Conciliación; no lo anules manualmente.');
            abort_if($row->labor_stage_id !== null, 422, 'Corrige la etapa para anular su costo de mano de obra.');
            abort_if($row->voided_at, 409, 'Este movimiento ya fue anulado.');
            $after = ['voided_at' => now(), 'void_reason' => $data['reason']];
            $query->update($after);
            Tracking::event($project, $request->user(), 'movement.voided', $after + (array) $row, (array) $row);
        });

        return response()->json(['voided' => true]);
    }
}
