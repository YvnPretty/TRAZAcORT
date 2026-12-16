<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

final class RequestCompensation
{
    public static function clear(int $requestId): void
    {
        DB::table('request_compensation_plans')->where('request_id', $requestId)->delete();
    }

    public static function activate(int $requestId, int $projectId, array $team, int $actorId): void
    {
        $plan = DB::table('request_compensation_plans')->where('request_id', $requestId)->whereIn('user_id', $team)->get();
        foreach ($plan as $line) {
            DB::table('project_members')->where('project_id', $projectId)->where('user_id', $line->user_id)
                ->whereNull('hourly_cents')->update(['hourly_cents' => $line->hourly_cents]);
            DB::table('project_compensations')->insert(['project_id' => $projectId, 'user_id' => $line->user_id,
                'amount_cents' => $line->amount_cents, 'revision' => 1, 'updated_by' => $line->created_by ?? $actorId,
                'updated_at' => now()]);
        }
    }

    public static function display(int $pesos, ?object $quote): array
    {
        return ['currency' => $quote->currency ?? 'MXN', 'agreed_cents' => PaymentCurrency::fromPesos(
            $pesos, (int) ($quote->rate_units ?? ProjectTracking::RATE_SCALE))];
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
            ->get(['r.id', 'r.title', 'r.delivery_tasks', 'p.hours_hundredths', 'p.hourly_cents', 'p.amount_cents'])
            ->map(function ($row) use ($userId) {
                $tasks = json_decode($row->delivery_tasks ?? '[]', true, flags: JSON_THROW_ON_ERROR);
                $quote = ! $tasks ? null : DB::table('project_quotes')->where('request_id', $row->id)->where('status', 'accepted')->latest('version')->first();
                $data = (array) $row + self::display((int) $row->amount_cents, $quote);
                $data['rate'] = self::display((int) $row->hourly_cents, $quote)['agreed_cents'];
                $data['tasks'] = array_values(array_filter($tasks, fn ($task) => $task['assignee_id'] === $userId));
                unset($data['delivery_tasks']);
                return $data;
            })->all();
    }
}
