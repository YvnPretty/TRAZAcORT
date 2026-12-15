<?php

namespace App\Support;

use App\Models\Project;
use Illuminate\Support\LazyCollection;

final class AuditRows
{
    private const ACTIONS = [
        'trial.started' => 'Proyecto de prueba iniciado sin cobro',
        'request.started' => 'Cotización aceptada al iniciar el proyecto',
        'team.rate' => 'Tarifa de integrante actualizada', 'plan.updated' => 'Plan financiero actualizado',
        'hours.approved' => 'Horas aprobadas', 'hours.returned' => 'Corrección de horas solicitada',
        'hours.reset' => 'Revisión de horas invalidada',
        'project.created' => 'Proyecto creado', 'project.updated' => 'Proyecto editado',
        'milestone.created' => 'Etapa creada', 'milestone.updated' => 'Etapa editada',
        'movement.created' => 'Movimiento registrado', 'movement.voided' => 'Movimiento anulado',
        'message.created' => 'Mensaje publicado', 'repository.linked' => 'Acceso a código actualizado',
        'team.assigned' => 'Integrante asignado', 'team.removed' => 'Acceso al proyecto retirado',
        'repository.proposed' => 'Repositorio propuesto', 'budget.version_saved' => 'Versión de presupuesto guardada',
    ];

    private const KINDS = ['cost' => 'Costo interno', 'invoice' => 'Factura', 'advance' => 'Anticipo',
        'payment' => 'Pago', 'surcharge' => 'Recargo'];

    private const FIELDS = [
        'name' => 'Nombre', 'title' => 'Título', 'status' => 'Estado', 'responsible' => 'Responsable',
        'technologies' => 'Tecnologías', 'customer_id' => 'Cliente (ID)', 'start_date' => 'Inicio',
        'delivery_date' => 'Entrega', 'due_on' => 'Fecha límite', 'completed_on' => 'Fecha de entrega',
        'planned_hours' => 'Horas previstas', 'actual_hours' => 'Horas reales',
    ];

    public static function for(Project $project, AuditFilters $filters): LazyCollection
    {
        return $filters->events($project)->cursor()->map(self::map(...));
    }

    public static function actionLabel(string $action, string $fallback = 'Otro cambio'): string
    {
        return self::ACTIONS[$action] ?? $fallback;
    }

    public static function decimal(int $value, int $places = 2): string
    {
        $scale = 10 ** $places;

        return ($value < 0 ? '-' : '').intdiv(abs($value), $scale).'.'
            .str_pad((string) (abs($value) % $scale), $places, '0', STR_PAD_LEFT);
    }

    private static function map(object $row): array
    {
        $after = json_decode($row->after, true, flags: JSON_THROW_ON_ERROR);
        $before = $row->before ? json_decode($row->before, true, flags: JSON_THROW_ON_ERROR) : [];
        $finance = in_array($row->action, ['movement.created', 'movement.voided'], true);

        return [
            'id' => (int) $row->id, 'date' => (string) $row->created_at, 'actor' => $row->actor,
            'action' => self::actionLabel($row->action),
            'kind' => $finance ? (self::KINDS[$after['kind'] ?? ''] ?? '') : '',
            'currency' => $finance ? (string) ($after['currency'] ?? '') : '',
            'original' => $finance ? self::decimal((int) $after['original_cents']) : '',
            'rate' => $finance ? self::decimal((int) $after['rate_units'], 6) : '',
            'mxn' => $finance ? self::decimal((int) $after['mxn_cents']) : '',
            'detail' => self::detail($row->action, $after, $before),
        ];
    }

    private static function detail(string $action, array $after, array $before): string
    {
        if (in_array($action, ['movement.created', 'movement.voided'], true)) {
            $parts = [$after['concept'] ?? ''];
            if (isset($after['technology'])) {
                $parts[] = $after['technology'];
            }
            if (isset($after['worker'])) {
                $parts[] = 'MXN '.self::decimal($after['worker']['hourly_cents']).' por hora';
            }
            if (isset($after['occurred_on'])) {
                $parts[] = 'Fecha del movimiento: '.$after['occurred_on'];
            }
            if (isset($after['percent_units'], $after['base_cents'])) {
                $parts[] = self::decimal((int) $after['percent_units']).'% sobre MXN '.self::decimal((int) $after['base_cents']);
            }
            if (isset($after['void_reason'])) {
                $parts[] = 'Motivo: '.$after['void_reason'];
            }

            return implode(' · ', array_filter($parts));
        }
        if ($action === 'request.started') {
            $quote = $after['quote'];

            $currency = $quote['currency'] ?? 'MXN';
            $money = $currency.' '.self::decimal($quote['amount_cents']);
            if ($currency !== 'MXN') {
                $money .= ' · Equivalente MXN '.self::decimal($quote['mxn_cents'])
                    .' · Tipo de cambio '.rtrim(rtrim(self::decimal($quote['rate_units'], 6), '0'), '.');
                if (isset($quote['base_mxn_cents'])) {
                    $money .= ' · Base MXN '.self::decimal($quote['base_mxn_cents']);
                }
            }

            return sprintf('Solicitud #%d · v%d · %s · Cliente #%d · Aceptada %s · Entrega %s · %s',
                $after['request_id'], $quote['version'], $money, $after['client_id'], $quote['decided_at'], $quote['delivery_on'], $quote['scope']);
        }
        if (str_starts_with($action, 'hours.')) {
            return ($after['title'] ?? 'Etapa').' · '.($after['actual_hours'] ?? '—').' h reales'
                .(isset($after['review_reason']) ? ' · '.$after['review_reason'] : '');
        }
        if ($action === 'team.rate') {
            return 'Integrante #'.$after['user_id'].' · '.$after['specialty'].' · MXN '.self::decimal($after['hourly_cents']).'/h';
        }
        if ($action === 'plan.updated') {
            return 'Contrato MXN '.self::decimal($after['price_cents']).' · Presupuesto MXN '.self::decimal($after['budget_cents']);
        }
        if ($action === 'budget.version_saved') {
            return 'Versión '.($after['number'] ?? '—').' · '.($after['label'] ?? '')
                .(isset($after['totals']['total_cost']) ? ' · Total MXN '.self::decimal((int) $after['totals']['total_cost']) : '');
        }
        if ($action === 'message.created') {
            return 'Visibilidad: '.(($after['visibility'] ?? '') === 'shared' ? 'Cliente y equipo' : 'Equipo');
        }
        if (! str_starts_with($action, 'project.') && ! str_starts_with($action, 'milestone.')) {
            return '';
        }

        $parts = [];
        foreach (self::FIELDS as $key => $label) {
            $value = $after[$key] ?? null;
            if ($value === null && ! array_key_exists($key, $before)) {
                continue;
            }
            $previous = $before[$key] ?? null;
            if ($value === $previous) {
                continue;
            }
            $render = fn ($x) => is_array($x) ? implode(', ', array_filter($x, 'is_string')) : ($x ?? '—');
            $parts[] = $label.': '.($before ? $render($previous).' → ' : '').$render($value);
        }

        return implode(' · ', $parts);
    }
}
