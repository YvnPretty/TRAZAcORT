<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class CollaboratorWork
{
    public static function active(int $userId, Collection $projects): Collection
    {
        if ($projects->isEmpty()) return collect();
        $ids = $projects->pluck('id');
        $tasks = DB::table('project_milestones')->whereIn('project_id', $ids)->where('assignee_id', $userId)
            ->orderByRaw('CASE WHEN due_on IS NULL THEN 1 ELSE 0 END')->orderBy('due_on')->orderBy('id')
            ->get(['id', 'project_id', 'title', 'planned_hours', 'due_on', 'status'])->groupBy('project_id');
        $pay = DB::table('project_compensations')->whereIn('project_id', $ids)->where('user_id', $userId)
            ->get(['project_id', 'amount_cents', 'paid_at'])->keyBy('project_id');
        $quotes = DB::table('project_quotes as q')->join('project_requests as r', 'r.id', '=', 'q.request_id')
            ->whereIn('r.project_id', $ids)->whereNotNull('r.delivery_manager_id')->where('q.status', 'accepted')
            ->orderByDesc('q.version')->get(['r.project_id', 'q.currency', 'q.rate_units', 'r.automatic_key'])->unique('project_id')->keyBy('project_id');

        $rates = DB::table('project_members as m')
            ->leftJoin('project_requests as r', 'r.project_id', '=', 'm.project_id')
            ->leftJoin('request_compensation_plans as p', fn ($j) => $j->on('p.request_id', '=', 'r.id')->on('p.user_id', '=', 'm.user_id'))
            ->whereIn('m.project_id', $ids)->where('m.user_id', $userId)
            ->selectRaw('m.project_id, coalesce(m.hourly_cents, p.hourly_cents) as rate')->pluck('rate', 'project_id');
        return $projects->map(function ($project) use ($tasks, $pay, $quotes, $rates) {
            $rate = (int) $rates->get($project->id);
            $payment = $project->demo_manager_id === null ? $pay->get($project->id) : null;

            return [
                'id' => $project->id, 'title' => $project->name, 'is_demo' => $project->demo_manager_id !== null,
                'tasks' => $tasks->get($project->id, []),
                'payment' => $payment ? RequestCompensation::display((int) $payment->amount_cents, $quotes->get($project->id))
                    + ['hourly_cents' => $rate, 'rate' => RequestCompensation::display($rate, $quotes->get($project->id))['agreed_cents'],
                        'paid_at' => $payment->paid_at, 'estimated' => $quotes->get($project->id)?->automatic_key !== null] : null,
            ];
        });
    }

    public static function pending(int $userId): array
    {
        return array_map(fn ($row) => [
            'id' => $row['id'], 'title' => $row['title'], 'payment' => [
                'rate' => $row['rate'], 'hourly_cents' => $row['hourly_cents'],
                'currency' => $row['currency'], 'agreed_cents' => $row['agreed_cents'],
            ],
            'tasks' => array_map(fn ($task) => [
                'title' => $task['title'], 'planned_hours' => $task['hours'], 'due_on' => $task['due_on'],
                'status' => 'planning',
            ], $row['tasks']),
        ], RequestCompensation::pendingFor($userId));
    }
}
