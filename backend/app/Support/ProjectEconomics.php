<?php

namespace App\Support;

use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ProjectEconomics
{
    public static function workers(Project $project): Collection
    {
        return DB::table('project_members as m')->join('users as u', 'u.id', '=', 'm.user_id')
            ->where('m.project_id', $project->id)->where('u.active', true)->whereIn('u.role', ['usuario', 'colaborador'])
            ->orderBy('u.name')->get(['u.id', 'u.name', 'm.specialty', 'm.hourly_cents']);
    }

    public static function lines(?string $json): array
    {
        return json_decode($json ?? '[]', true, flags: JSON_THROW_ON_ERROR);
    }

    /** Keep the original rate for unchanged hours, including after an assignment ends. */
    public static function capture(Project $project, User $actor, array $data, ?object $before): ?string
    {
        $old = collect(self::lines($before?->labor))->keyBy('id');
        $internal = in_array($actor->role, ['administrador', 'gestor'], true);
        $hours = (int) ($data['actual_hours'] ?? 0);
        $entries = $data['workers'] ?? null;
        if ($entries === null) {
            if ($old->isNotEmpty() && $hours === (int) $before->actual_hours) {
                return $before->labor;
            }
            $entries = (! $internal && $hours > 0) ? [['id' => $actor->id, 'hours' => $hours]] : [];
        }
        $requested = collect($entries)->mapWithKeys(fn ($entry) => [(int) $entry['id'] => (int) $entry['hours']])->sortKeys();
        if ($requested->count() !== count($entries) || ($requested->isNotEmpty() && $requested->sum() !== $hours)) {
            throw ValidationException::withMessages(['workers' => 'El desglose debe sumar las horas reales, sin repetir integrantes.']);
        }
        if (! $internal) {
            foreach ($old->keys()->merge($requested->keys())->unique() as $id) {
                abort_if($id !== $actor->id && ($old->get($id)['hours'] ?? 0) !== $requested->get($id, 0), 403, 'Solo puedes cambiar tus propias horas.');
            }
            abort_if($hours > 0 && $requested->isEmpty(), 422, 'Registra tus horas en el desglose.');
        }
        if ($requested->isEmpty()) {
            return null;
        }
        $team = self::workers($project)->keyBy('id');
        $lines = [];
        foreach ($requested as $id => $value) {
            $previous = $old->get($id);
            if ($previous && $previous['hours'] === $value && $previous['hourly_cents'] !== null) {
                $lines[] = $previous;

                continue;
            }
            $member = $team->get($id);
            abort_unless($member, 422, 'Selecciona un integrante activo de este proyecto.');
            $lines[] = ['id' => $id, 'name' => $member->name, 'hours' => $value, 'hourly_cents' => $member->hourly_cents];
        }

        return json_encode($lines, JSON_THROW_ON_ERROR);
    }

    public static function post(Project $project, User $actor, object $stage): void
    {
        if (! $stage->actual_hours) {
            return;
        }
        $entries = self::lines($stage->labor);
        abort_if(array_sum(array_column($entries, 'hours')) !== $stage->actual_hours, 422, 'Distribuye todas las horas entre los integrantes antes de aprobar.');
        foreach ($entries as $line) {
            abort_unless($line['hourly_cents'] > 0, 422, 'Configura las tarifas y vuelve a guardar la etapa antes de aprobar.');
            $cost = $line['hours'] * $line['hourly_cents'];
            $row = ['project_id' => $project->id, 'user_id' => $actor->id, 'kind' => 'cost', 'labor_stage_id' => $stage->id,
                'concept' => mb_substr('Mano de obra · '.$line['name'].' · '.$line['hours'].' h · '.$stage->title, 0, 180),
                'currency' => 'MXN', 'rate_units' => ProjectTracking::RATE_SCALE, 'original_cents' => $cost, 'mxn_cents' => $cost,
                'occurred_on' => today()->toDateString(), 'created_at' => now()];
            $row['id'] = DB::table('project_movements')->insertGetId($row);
            ProjectTracking::event($project, $actor, 'movement.created', $row + ['worker' => $line]);
        }
    }

    public static function reverse(Project $project, User $actor, int $stage): void
    {
        $query = DB::table('project_movements')->where('project_id', $project->id)->where('labor_stage_id', $stage)->whereNull('voided_at');
        $rows = $query->lockForUpdate()->get();
        if ($rows->isEmpty()) {
            return;
        }
        abort_unless(in_array($actor->role, ['administrador', 'gestor'], true), 403, 'Solicita al gestor la corrección de las horas ya costeadas.');
        $changes = ['voided_at' => now(), 'void_reason' => 'Revisión invalidada por cambio en la etapa'];
        $query->update($changes);
        foreach ($rows as $row) {
            ProjectTracking::event($project, $actor, 'movement.voided', $changes + (array) $row, (array) $row);
        }
    }

    public static function summary(Project $project, Collection $rows, array $totals): array
    {
        $cost = $totals['total_cost'];
        $price = $project->price_cents;
        $budget = $project->budget_cents;
        $active = $rows->whereNull('voided_at')->where('kind', 'cost');
        $labor = (int) $active->whereNotNull('labor_stage_id')->sum('mxn_cents');
        $tech = $active->whereNotNull('technology')->groupBy('technology')->map(fn ($group, $name) => ['name' => (string) $name, 'cents' => (int) $group->sum('mxn_cents')])->values();

        return ['labor' => $labor, 'technologies' => $tech, 'other' => $totals['cost'] - $labor - $tech->sum('cents'),
            'profit' => $price === null ? null : $price - $cost, 'margin' => $price ? round(($price - $cost) / $price * 100, 2) : null,
            'remaining' => $budget === null ? null : $budget - $cost, 'to_invoice' => $price === null ? null : max(0, $price - $totals['invoiced']),
            'over_invoiced' => $price === null ? null : max(0, $totals['invoiced'] - $price)];
    }
}
