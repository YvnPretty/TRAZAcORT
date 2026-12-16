<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class RequestCompensation
{
    public static function capture(Request $request, int $requestId, array $team): void
    {
        $data = $request->validate([
            'pay_plan' => ['sometimes', 'required', 'array', 'list', 'min:1', 'max:100'],
            'pay_plan.*' => ['required', 'array:user_id,hours,rate'],
            'pay_plan.*.user_id' => ['required', 'integer', 'distinct'],
            'pay_plan.*.hours' => ['required', 'numeric', 'gt:0', 'regex:/^\d{1,4}(?:\.\d{1,2})?$/D'],
            'pay_plan.*.rate' => ['required', 'numeric', 'gt:0', 'regex:/^\d{1,5}(?:\.\d{1,2})?$/D'],
        ]);
        if (! isset($data['pay_plan'])) {
            if (DB::table('request_compensation_plans')->where('request_id', $requestId)->exists()) {
                throw ValidationException::withMessages(['pay_plan' => 'Captura las horas y la tarifa de todos los integrantes seleccionados.']);
            }
            return; // Keep compatibility with assignments created before this feature.
        }
        $ids = array_map('intval', array_column($data['pay_plan'], 'user_id'));
        if (count($ids) !== count($team) || array_diff($ids, $team)) {
            throw ValidationException::withMessages(['pay_plan' => 'Cada integrante seleccionado necesita horas y tarifa; no incluyas personas fuera del equipo.']);
        }
        $records = [];
        foreach ($data['pay_plan'] as $line) {
            $hours = ProjectTracking::scaled((string) $line['hours'], 2);
            $rate = ProjectTracking::scaled((string) $line['rate'], 2);
            $amount = ProjectTracking::round($hours * $rate, 100);
            if ($amount < 1 || $amount > 9999999999) {
                throw ValidationException::withMessages(['pay_plan' => 'El pago previsto debe quedar entre 0.01 y 99,999,999.99 MXN.']);
            }
            $records[] = ['request_id' => $requestId, 'user_id' => (int) $line['user_id'],
                'hours_hundredths' => $hours, 'hourly_cents' => $rate, 'amount_cents' => $amount,
                'created_by' => $request->user()->id];
        }
        self::clear($requestId);
        DB::table('request_compensation_plans')->insert($records);
    }

    public static function clear(int $requestId): void
    {
        DB::table('request_compensation_plans')->where('request_id', $requestId)->delete();
    }

    public static function activate(int $requestId, int $projectId, array $team, int $actorId): void
    {
        $plan = DB::table('request_compensation_plans')->where('request_id', $requestId)->whereIn('user_id', $team)->get();
        foreach ($plan as $line) {
            DB::table('project_compensations')->insert(['project_id' => $projectId, 'user_id' => $line->user_id,
                'amount_cents' => $line->amount_cents, 'revision' => 1, 'updated_by' => $line->created_by ?? $actorId,
                'updated_at' => now()]);
        }
    }

    public static function pendingFor(int $userId): array
    {
        return DB::table('request_compensation_plans as p')->join('project_requests as r', 'r.id', '=', 'p.request_id')
            ->join('customers as c', 'c.id', '=', 'r.customer_id')
            ->where('p.user_id', $userId)->where('c.active', true)->where('r.status', 'assigned')
            ->whereNull('r.project_id')->whereNull('r.instant_key')
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('project_quotes as q')->whereColumn('q.request_id', 'r.id')
                ->where('q.status', 'accepted')->where('q.delivery_on', '>=', today()->toDateString()))
            ->orderByDesc('r.assigned_at')
            ->get(['r.id', 'r.title', 'p.hours_hundredths', 'p.hourly_cents', 'p.amount_cents'])->all();
    }
}
