<?php

namespace App\Support;

use App\Models\Project;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class GatewayCheckout
{
    public static function quote(object $request): ?object
    {
        if (! $request->automatic_key || $request->instant_payment !== null) return null;
        $quote = DB::table('project_quotes')->where('request_id', $request->id)->latest('version')->first();
        return $quote?->status === 'accepted' ? $quote : null;
    }

    public static function remaining(object $request, object $quote, string $mode): int
    {
        $received = DB::table('gateway_payments')->where('request_id', $request->id)->where('mode', $mode)
            ->where('status', 'paid')->get()->sum(fn ($p) => GatewayLedger::credited($p));
        if ($request->project_id && $mode === 'live') {
            $manual = DB::table('project_movements')->where('project_id', $request->project_id)
                ->whereNull('gateway_payment_id')->whereNull('voided_at')->whereIn('kind', ['payment', 'advance'])->sum('mxn_cents');
            // A round-up here prevents charging an extra foreign cent after a prior external payment.
            $manual = min((int) $manual, (int) $quote->mxn_cents);
            $received += intdiv($manual * ProjectTracking::RATE_SCALE + $quote->rate_units - 1, $quote->rate_units);
        }

        return max(0, (int) $quote->amount_cents - (int) $received);
    }

    public static function open(object $request, int $quoteId, ?string $amount, bool $plan = false): string
    {
        $mode = StripeGateway::mode();
        abort_if($mode === 'disabled', 503, 'La pasarela aún no está habilitada.');
        $payment = DB::transaction(function () use ($request, $quoteId, $amount, $mode, $plan) {
            $request = DB::table('project_requests')->where('id', $request->id)->lockForUpdate()->first();
            if ($request->project_id) Project::lockForUpdate()->findOrFail($request->project_id);
            $quote = self::quote($request);
            abort_unless($quote && (int) $quote->id === $quoteId
                && ($request->project_id || $quote->delivery_on >= today()->toDateString()),
                409, 'La cotización ya no está disponible para cobro.');
            if ($mode === 'live') {
                $review = DB::table('gateway_payments')->where('request_id', $request->id)->where('mode', 'live')
                    ->where('disputed', true)->exists();
                abort_if($review, 409, 'Hay un cobro en disputa. Gestiona la revisión en Stripe antes de solicitar otro cobro.');
            }
            $existing = DB::table('gateway_payments')->where('request_id', $request->id)->where('mode', $mode)
                ->whereIn('status', ['creating', 'open'])->latest('id')->first();
            $remaining = self::remaining($request, $quote, $mode);
            $cents = $amount === null ? $remaining : ProjectTracking::scaled($amount, 2);
            abort_if(DB::table('gateway_payments')->where('request_id', $request->id)->where('mode', $mode)
                ->where('installment', 1)->where('status', 'paid')->exists(), 409, 'Ya existe un plan para esta solicitud.');
            if ($plan) {
                abort_unless($mode === 'test' && !config('services.stripe.automatic_tax') && $amount === null
                    && $remaining === (int) $quote->amount_cents, 422, 'No se puede dividir este saldo.');
                $cents = $remaining - 2 * intdiv($remaining + 1, 3);
            }
            if ($existing) {
                abort_if($plan !== (bool) $existing->installment, 409, 'Ya existe otro tipo de pago abierto.');
                abort_if($amount !== null && $cents !== (int) $existing->amount_cents, 409,
                    'Ya hay un cobro abierto por otro importe. Revísalo antes de cambiar el monto.');
                return $existing;
            }
            abort_if($cents < ($quote->currency === 'MXN' ? 1000 : 50) || $cents > min(99999999, $remaining), 422,
                'El importe supera el saldo o está fuera del rango admitido por Stripe.');
            $data = ['installment' => $plan ? 1 : null, 'consented_at' => $plan ? now() : null,
                'request_id' => $request->id, 'quote_id' => $quote->id,
                'checkout_key' => (string) Str::uuid(), 'mode' => $mode, 'status' => 'creating', 'currency' => $quote->currency,
                'amount_cents' => $cents, 'rate_units' => $quote->rate_units,
                'automatic_tax' => (bool) config('services.stripe.automatic_tax'), 'created_at' => now(), 'updated_at' => now()];
            $id = DB::table('gateway_payments')->insertGetId($data);
            return DB::table('gateway_payments')->find($id);
        }, 3);
        $session = $payment->session_id ? StripeGateway::retrieve($payment->session_id) : StripeGateway::create($payment, $request->title);
        $id = (string) ($session['id'] ?? '');
        abort_unless(preg_match('/^cs_'.($mode === 'live' ? 'live' : 'test').'_[A-Za-z0-9_]{3,180}$/D', $id), 503,
            'La sesión recibida no corresponde al entorno de cobro.');
        DB::table('gateway_payments')->where('id', $payment->id)->where('status', 'creating')
            ->update(['session_id' => $id, 'status' => 'open', 'updated_at' => now()]);
        if (($session['status'] ?? null) === 'expired' || ($session['status'] ?? null) === 'complete') {
            GatewaySync::reconcile($payment, $id);
            abort(409, 'Stripe actualizó el estado del cobro. Actualiza antes de continuar.');
        }

        return StripeGateway::checkoutUrl($session);
    }
}
