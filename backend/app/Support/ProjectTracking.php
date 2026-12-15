<?php

namespace App\Support;

use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class ProjectTracking
{
    public const PROJECT_FIELDS = ['customer_id', 'name', 'responsible', 'technologies', 'start_date', 'delivery_date', 'status'];
    public const MILESTONE_FIELDS = ['title', 'status', 'due_on', 'completed_on', 'planned_hours', 'actual_hours'];
    public const RATE_SCALE = 1000000;

    public static function scaled(string $decimal, int $digits): int
    {
        [$whole, $fraction] = array_pad(explode('.', $decimal, 2), 2, '');

        return (int) ($whole.str_pad($fraction, $digits, '0'));
    }

    public static function round(int $numerator, int $scale): int
    {
        return intdiv($numerator + intdiv($scale, 2), $scale);
    }

    public static function movements(Project $project): Collection
    {
        return DB::table('project_movements')->where('project_id', $project->id)
            ->orderByDesc('occurred_on')->orderByDesc('id')->get();
    }

    public static function milestones(Project $project): Collection
    {
        return DB::table('project_milestones')->leftJoin('users as stage_assignee', 'project_milestones.assignee_id', '=', 'stage_assignee.id')
            ->where('project_milestones.project_id', $project->id)->orderBy('project_milestones.id')
            ->get(['project_milestones.*', 'stage_assignee.name as assignee_name']);
    }

    public static function totals(Collection $rows): array
    {
        $active = $rows->whereNull('voided_at');
        $sum = fn (string $kind) => (int) $active->where('kind', $kind)->sum('mxn_cents');
        $cost = $sum('cost');
        $extra = $sum('surcharge');
        $invoiced = $sum('invoice');
        $advance = $sum('advance');
        $payment = $sum('payment');
        $collected = $advance + $payment;

        return [
            'cost' => $cost, 'surcharges' => $extra, 'total_cost' => $cost + $extra,
            'invoiced' => $invoiced, 'advances' => $advance, 'payments' => $payment,
            'collected' => $collected, 'balance' => max(0, $invoiced - $collected),
            'credit' => max(0, $collected - $invoiced),
        ];
    }

    public static function event(Project $project, User $user, string $action, array $after, ?array $before = null): void
    {
        DB::table('project_events')->insert([
            'project_id' => $project->id, 'user_id' => $user->id, 'actor' => $user->name,
            'action' => $action, 'before' => $before === null ? null : json_encode($before, JSON_THROW_ON_ERROR),
            'after' => json_encode($after, JSON_THROW_ON_ERROR), 'created_at' => now(),
        ]);
    }
}
