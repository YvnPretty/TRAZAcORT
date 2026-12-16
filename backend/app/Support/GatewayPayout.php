<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

final class GatewayPayout
{
    public static function sync(string $id): void
    {
        abort_unless(preg_match('/^po_[A-Za-z0-9_]{3,185}$/D', $id), 422);
        $payout = StripeGateway::read('/payouts/'.$id);
        $mode = StripeGateway::mode();
        abort_unless(($payout['id'] ?? null) === $id && ($payout['livemode'] ?? null) === ($mode === 'live'), 422);
        // Only an automatic payout has a Stripe-provided, queryable transaction breakdown.
        if (($payout['automatic'] ?? null) !== true) return;
        $updates = ['payout_status' => $payout['status'] ?? 'pending',
            'payout_arrival_on' => isset($payout['arrival_date']) ? gmdate('Y-m-d', (int) $payout['arrival_date']) : null];
        DB::table('gateway_payments')->where('mode', $mode)->where('payout_id', $id)->update($updates);
        if (($payout['reconciliation_status'] ?? null) !== 'completed') return;
        $after = null;
        for ($page = 0; $page < 100; $page++) {
            $rows = StripeGateway::read('/balance_transactions', array_filter([
                'payout' => $id, 'limit' => 100, 'starting_after' => $after,
            ]));
            $txns = array_column($rows['data'] ?? [], 'id');
            if ($txns) {
                DB::table('gateway_payments')->where('mode', $mode)->whereIn('balance_id', $txns)
                    ->update($updates + ['payout_id' => $id]);
            }
            if (! ($rows['has_more'] ?? false)) return;
            $next = end($txns);
            abort_if(! $next || $next === $after, 503, 'No se pudo recorrer la liquidación completa.');
            $after = $next;
        }
        abort(503, 'La liquidación excede el límite de conciliación automática.');
    }
}
