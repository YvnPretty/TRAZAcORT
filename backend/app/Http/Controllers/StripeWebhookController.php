<?php

namespace App\Http\Controllers;

use App\Support\GatewaySync;
use App\Support\GatewayPayout;
use App\Support\StripeGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class StripeWebhookController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $event = StripeGateway::signature($request->getContent(), (string) $request->header('Stripe-Signature'));
        $type = $event['type'] ?? '';
        $object = $event['data']['object'] ?? [];
        if ($type === 'invoice.paid' && StripeGateway::mode() === 'test') {
            \App\Support\TestInstallments::invoice($object);
        }
        $row = null;
        $session = null;
        if (in_array($type, ['checkout.session.completed', 'checkout.session.async_payment_succeeded',
            'checkout.session.async_payment_failed', 'checkout.session.expired'], true)) {
            $session = $object['id'] ?? null;
            if (is_string($session)) {
                $row = DB::table('gateway_payments')->where('session_id', $session)->first();
                if (! $row && is_string($object['metadata']['gateway_key'] ?? null)) {
                    $row = DB::table('gateway_payments')->where('checkout_key', $object['metadata']['gateway_key'])->first();
                }
            }
        } elseif (in_array($type, ['payout.reconciliation_completed', 'payout.paid', 'payout.failed', 'payout.canceled'], true)) {
            if (is_string($object['id'] ?? null)) GatewayPayout::sync($object['id']);
        } elseif (in_array($type, ['charge.refunded', 'charge.updated', 'charge.dispute.created',
            'charge.dispute.closed', 'charge.dispute.funds_withdrawn', 'charge.dispute.funds_reinstated'], true)) {
            $charge = str_starts_with($type, 'charge.dispute.') ? ($object['charge'] ?? null) : ($object['id'] ?? null);
            if (is_string($charge)) $row = DB::table('gateway_payments')->where('charge_id', $charge)->first();
        }
        if ($row) GatewaySync::reconcile($row, $session);

        return response()->json(['received' => true]);
    }
}
