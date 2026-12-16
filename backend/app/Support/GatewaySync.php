<?php

namespace App\Support;

use App\Models\Project;
use Illuminate\Support\Facades\DB;

final class GatewaySync
{
    public static function reconcile(object $known, ?string $recoveryId = null): void
    {
        abort_unless($known->mode === StripeGateway::mode(), 409, 'La sesión pertenece a otro entorno de Stripe.');
        $sessionId = $known->session_id ?? $recoveryId;
        abort_unless($sessionId, 409, 'Aún no hay una sesión registrada en Stripe.');
        $session = StripeGateway::retrieve($sessionId);
        DB::transaction(function () use ($known, $sessionId, $session): void {
            $request = DB::table('project_requests')->where('id', $known->request_id)->lockForUpdate()->first();
            $project = $request?->project_id ? Project::lockForUpdate()->findOrFail($request->project_id) : null;
            $query = DB::table('gateway_payments')->where('id', $known->id);
            $payment = (clone $query)->lockForUpdate()->first();
            abort_unless($payment && ($session['id'] ?? null) === $sessionId
                && (! $payment->session_id || $payment->session_id === $sessionId)
                && ($session['livemode'] ?? null) === ($payment->mode === 'live'), 422, 'El cobro no corresponde a la sesión.');
            abort_unless($payment->session_id || ($session['metadata']['gateway_key'] ?? null) === $payment->checkout_key,
                422, 'La sesión recuperada no corresponde al cobro.');
            if (($session['payment_status'] ?? null) !== 'paid') {
                if ($payment->status !== 'paid' && ($session['status'] ?? null) === 'expired') {
                    $query->update(['status' => 'expired', 'session_id' => $sessionId, 'updated_at' => now()]);
                }
                return;
            }
            $fields = self::verifiedFields($payment, $session) + ['session_id' => $sessionId];
            $changed = collect($fields)->contains(fn ($value, $key) => $value != $payment->$key);
            if ($changed) $query->update($fields + ['updated_at' => now()]);
            if ($project) GatewayLedger::post((object) ($fields + (array) $payment), $project, $changed);
        }, 3);
        if ($known->installment == 1 && $known->mode === 'test') {
            TestInstallments::schedule($known->id, $session);
        }
    }

    private static function verifiedFields(object $payment, array $session): array
    {
        $intent = $session['payment_intent'] ?? null;
        $charge = $intent['latest_charge'] ?? null;
        $base = (int) $payment->amount_cents;
        $total = $session['amount_total'] ?? null;
        $tax = $session['total_details']['amount_tax'] ?? 0;
        abort_unless(is_array($intent) && ($intent['status'] ?? null) === 'succeeded'
            && is_array($charge) && ($charge['paid'] ?? null) === true && ($charge['captured'] ?? true) === true
            && is_string($charge['id'] ?? null) && str_starts_with($charge['id'], 'ch_')
            && is_int($total) && is_int($tax) && $tax >= 0 && ($payment->automatic_tax || $tax === 0)
            && ($session['amount_subtotal'] ?? $total) === $base && $total === $base + $tax
            && strtolower((string) ($session['currency'] ?? '')) === strtolower($payment->currency)
            && ($charge['amount'] ?? null) === $total
            && (! isset($charge['currency']) || strtolower($charge['currency']) === strtolower($payment->currency)),
            422, 'Stripe confirmó datos diferentes a los de la cotización.');
        $refund = $charge['amount_refunded'] ?? 0;
        abort_unless(is_int($refund) && $refund >= 0 && $refund <= $total, 422);
        $disputed = ($charge['disputed'] ?? false) === true;
        // A taxed partial refund needs a principal/tax breakdown before credit can be released again.
        $creditRefund = $tax > 0 && $refund > 0 ? $base : min($refund, $base);
        $fields = ['status' => 'paid', 'charge_id' => $charge['id'], 'tax_cents' => $tax,
            'refund_total_cents' => $refund, 'refunded_cents' => $creditRefund, 'disputed' => $disputed,
            'confirmed_at' => $payment->confirmed_at ?? gmdate('Y-m-d H:i:s', (int) ($charge['created'] ?? now()->timestamp)),
            'reconciliation_status' => $disputed || $refund > 0 ? 'review' : 'pending_settlement'];
        $balance = $charge['balance_transaction'] ?? null;
        if (is_array($balance) && is_string($balance['id'] ?? null) && str_starts_with($balance['id'], 'txn_')
            && is_int($balance['amount'] ?? null) && is_int($balance['fee'] ?? null) && is_int($balance['net'] ?? null)
            && $balance['amount'] - $balance['fee'] === $balance['net']
            && preg_match('/^[a-z]{3}$/D', $balance['currency'] ?? '')) {
            if ($fields['reconciliation_status'] !== 'review') $fields['reconciliation_status'] = 'reconciled';
            $fields += ['balance_id' => $balance['id'], 'gross_settlement_cents' => $balance['amount'],
                'fee_cents' => $balance['fee'], 'net_cents' => $balance['net'],
                'settlement_currency' => strtoupper($balance['currency']),
                'available_on' => isset($balance['available_on']) ? gmdate('Y-m-d', (int) $balance['available_on']) : null];
        }
        return $fields;
    }
}
