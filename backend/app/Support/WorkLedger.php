<?php

namespace App\Support;

use App\Models\Project;
use Illuminate\Support\Facades\DB;

final class WorkLedger
{
    public static function for(Project $project, ?int $only = null): array
    {
        $workers = ProjectEconomics::workers($project)->keyBy('id');
        $stages = ProjectTracking::milestones($project);
        $rows = [];
        foreach ($stages as $stage) {
            if ($stage->status === 'cancelled') continue;
            foreach (ProjectEconomics::lines($stage->labor) as $line) {
                $id = $line['id'];
                if ($only && $only !== $id) continue;
                $rows[] = [
                    'stage' => $stage->id, 'title' => $stage->title, 'revision' => $stage->revision,
                    'worker' => $id, 'name' => $line['name'], 'hours' => $line['hours'],
                    'rate' => $line['hourly_cents'], 'amount' => $line['hourly_cents'] ? $line['hours']*$line['hourly_cents'] : null,
                    'state' => ($stage->hours_decision ?? 'pending'),
                    'reviewer' => $stage->reviewer,
                ];
            }
        }
        $history = [];
        $events = DB::table('project_events')->where('project_id', $project->id)
            ->whereIn('action', ['milestone.created','milestone.updated','hours.approved','hours.returned','hours.reset','team.rate'])
            ->orderByDesc('id')->get();
        foreach ($events as $event) {
            $after = json_decode($event->after,true);
            $before = json_decode($event->before ?? '{}',true);
            $old = collect(ProjectEconomics::lines($before['labor'] ?? null))->keyBy('id');
            $new = collect(ProjectEconomics::lines($after['labor'] ?? null))->keyBy('id');
            $ids = isset($after['user_id']) && $event->action === 'team.rate'
                ? [$after['user_id']] : $old->keys()->merge($new->keys())->unique();
            foreach ($ids as $id) {
                if ($only && $only !== (int)$id) continue;
                $line = $new->get($id);
                if ($event->action === 'milestone.updated' && $line === $old->get($id)
                    && empty($after['work_note']) && ($before['status'] ?? '') === ($after['status'] ?? '')) continue;
                $history[] = [
                    'id' => $event->id, 'worker' => $id, 'actor' => $event->actor, 'at' => $event->created_at,
                    'action' => $event->action, 'title' => $after['title'] ?? $after['specialty'] ?? '',
                    'name' => $line['name'] ?? $old->get($id)['name'] ?? $workers->get($id)?->name ?? '#'.$id,
                    'from' => $old->get($id)['hours'] ?? 0, 'hours' => $line['hours'] ?? $after['hours'] ?? 0,
                    'rate' => $line['hourly_cents'] ?? $after['hourly_cents'] ?? null,
                    'note' => $after['work_note'] ?? $after['review_reason'] ?? $after['reference'] ?? '',
                    'worked_on' => $after['worked_on'] ?? null,
                ];
            }
        }
        return ['rows'=>$rows, 'history'=>$history, 'rate'=>$only ? $workers->get($only)?->hourly_cents : null];
    }
}
