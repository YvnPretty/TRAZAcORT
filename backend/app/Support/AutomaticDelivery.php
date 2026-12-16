<?php

namespace App\Support;

use App\Models\Project;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class AutomaticDelivery
{
    public const AREAS = ['análisis', 'diseño', 'frontend', 'backend', 'pruebas', 'despliegue'];

    public static function assign(Request $request, object $row, object $quote): array
    {
        $quoted = $quote->work_catalog !== null;
        $fields = $request->validate([
            'workers' => ['required', 'array', 'list', 'min:1', 'max:30'],
            'workers.*' => ['array:id,rate,areas'],
            'workers.*.id' => ['required', 'integer', 'min:1', 'distinct'],
            'workers.*.rate' => [Rule::excludeIf($quoted), 'required', 'numeric', 'gt:0', 'regex:/^\d{1,5}(?:\.\d{1,2})?$/D'],
            'workers.*.areas' => ['required', 'array', 'list', 'min:1', 'max:6'],
            'workers.*.areas.*' => ['required', Rule::in(self::AREAS)],
            'tasks' => [Rule::excludeIf($quoted), 'required', 'array', 'list', 'min:1', 'max:60'],
            'tasks.*' => ['array:title,area,hours,due_on'],
            'tasks.*.title' => ['required', 'string', 'max:120'],
            'tasks.*.area' => ['required', Rule::in(self::AREAS)],
            'tasks.*.hours' => ['required', 'integer', 'min:1', 'max:2000'],
            'tasks.*.due_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:today', 'before_or_equal:'.$quote->delivery_on],
        ]);
        $workers = collect($fields['workers'])->keyBy('id');
        TrialProjectStart::checkTeam($workers->keys()->all());
        $hours = array_fill_keys($workers->keys()->all(), 0);
        $costs = $hours;
        $tasks = $quoted ? json_decode($quote->work_catalog, true, flags: JSON_THROW_ON_ERROR) : $fields['tasks'];
        // Largest tasks first. For each, pick the eligible person with the lightest load.
        uasort($tasks, fn ($a, $b) => $b['hours'] <=> $a['hours']);
        foreach ($tasks as $i => $task) {
            $eligible = $workers->filter(fn ($worker) => in_array($task['area'], $worker['areas'], true))->keys()->all();
            if (! $eligible) self::invalid("tasks.$i.area", 'No hay personal disponible para '.$task['area'].'.');
            usort($eligible, fn ($a, $b) => [$hours[$a], (int) $a] <=> [$hours[$b], (int) $b]);
            $id = (int) $eligible[0];
            $hours[$id] += (int) $task['hours'];
            $rate = $quoted ? $task['rate'] : $workers[$id]['rate'];
            $costs[$id] += ProjectTracking::scaled($rate, 2) * (int) $task['hours'];
            $tasks[$i]['due_on'] ??= $quote->delivery_on;
            $tasks[$i]['assignee_id'] = $id;
            unset($tasks[$i]['rate']);
        }
        ksort($tasks);
        $records = [];
        $total = 0;
        foreach (array_filter($hours) as $id => $hoursPlanned) {
            $amount = $costs[$id];
            $rate = ProjectTracking::round($amount, $hoursPlanned);
            if ($amount > 9999999999) self::invalid('workers', 'El monto del integrante es demasiado alto.');
            $converted = PaymentCurrency::fromPesos($amount, (int) $quote->rate_units);
            if ($converted < 1 || $converted > PaymentCurrency::MAX_CENTS) {
                self::invalid('workers', 'El monto de un integrante queda fuera del rango en la moneda acordada.');
            }
            $total += $converted;
            $records[] = ['request_id' => $row->id, 'user_id' => $id, 'hours_hundredths' => $hoursPlanned * 100,
                'hourly_cents' => $rate, 'amount_cents' => $amount, 'created_by' => $request->user()->id];
        }
        if ($total > (int) $quote->amount_cents) self::invalid('workers', 'El pago de mano de obra supera la cotización aceptada.');
        RequestCompensation::clear($row->id);
        DB::table('request_compensation_plans')->insert($records);

        return ['status' => 'assigned', 'team' => json_encode(array_column($records, 'user_id'), JSON_THROW_ON_ERROR),
            'delivery_tasks' => json_encode(array_values($tasks), JSON_THROW_ON_ERROR),
            'assigned_by' => $request->user()->id, 'assigned_at' => now()];
    }

    public static function openTasks(Project $project, User $actor, object $row): void
    {
        foreach (json_decode($row->delivery_tasks ?? '[]', true, flags: JSON_THROW_ON_ERROR) as $task) {
            $data = ['title' => $task['title'], 'status' => 'planning', 'due_on' => $task['due_on'],
                'assignee_id' => $task['assignee_id'], 'planned_hours' => $task['hours']];
            $id = DB::table('project_milestones')->insertGetId($data + [
                'project_id' => $project->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            ProjectTracking::event($project, $actor, 'milestone.created', $data + ['id' => $id, 'area' => $task['area']]);
        }
    }

    private static function invalid(string $key, string $message): never
    {
        throw ValidationException::withMessages([$key => $message]);
    }
}
