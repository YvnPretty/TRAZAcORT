<?php

namespace App\Support;

use App\Models\Project;
use Illuminate\Support\Facades\DB;

final class GatewayLedger
{
    public static function credited(object $row): int
    {
        if ($row->status !== 'paid' || $row->disputed) return 0;

        return max(0, (int) $row->amount_cents - (int) $row->refunded_cents);
    }

    public static function onProjectStart(int $requestId, Project $project): void
    {
        $payments = DB::table('gateway_payments')->where('request_id', $requestId)
            ->where('mode', 'live')->whereNotNull('confirmed_at')->lockForUpdate()->get();
        foreach ($payments as $payment) self::post($payment, $project, true);
    }

    public static function post(object $payment, Project $project, bool $changed): void
    {
        if ($payment->mode !== 'live') return;
        $query = DB::table('gateway_payments')->where('id', $payment->id);
        $old = $payment->project_movement_id
            ? DB::table('project_movements')->where('id', $payment->project_movement_id)->first() : null;
        $credit = self::credited($payment);
        $next = $old && ! $old->voided_at && (int) $old->original_cents === $credit ? $old->id : null;
        if ($old && ! $next && ! $old->voided_at) {
            DB::table('project_movements')->where('id', $old->id)->update([
                'voided_at' => now(), 'void_reason' => 'Ajuste del cobro confirmado por Stripe.',
            ]);
        }
        if ($credit > 0 && ! $next) {
            $next = DB::table('project_movements')->insertGetId([
                'project_id' => $project->id, 'gateway_payment_id' => $payment->id, 'kind' => 'payment',
                'concept' => 'Cobro Stripe confirmado', 'occurred_on' => substr((string) $payment->confirmed_at, 0, 10),
                'currency' => $payment->currency, 'original_cents' => $credit, 'rate_units' => $payment->rate_units,
                'mxn_cents' => PaymentCurrency::toPesos($credit, $payment->rate_units), 'created_at' => now(),
            ]);
        }
        if ($payment->project_movement_id !== $next) $query->update(['project_movement_id' => $next]);
        if ($changed || $payment->project_movement_id !== $next) {
            DB::table('project_events')->insert([
                'project_id' => $project->id, 'actor' => 'Stripe', 'action' => 'gateway.reconciled',
                'after' => json_encode([
                    'gateway_payment_id' => $payment->id, 'amount_cents' => $payment->amount_cents,
                    'tax_cents' => $payment->tax_cents, 'currency' => $payment->currency, 'credited_cents' => $credit,
                    'fee_cents' => $payment->fee_cents, 'net_cents' => $payment->net_cents,
                    'settlement_currency' => $payment->settlement_currency,
                    'reconciliation_status' => $payment->reconciliation_status, 'movement_id' => $next,
                    'refunded_cents' => $payment->refund_total_cents, 'disputed' => (bool) $payment->disputed,
                ], JSON_THROW_ON_ERROR), 'created_at' => now(),
            ]);
        }
    }
}
