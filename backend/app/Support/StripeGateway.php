<?php

namespace App\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

final class StripeGateway
{
    public static function mode(): string
    {
        $mode = config('services.stripe.mode');
        $key = (string) config('services.stripe.key');
        $secret = (string) config('services.stripe.webhook_secret');
        if (! str_starts_with($secret, 'whsec_')) return 'disabled';
        if ($mode === 'test' && preg_match('/^(sk|rk)_test_/', $key)) return 'test';
        if ($mode === 'live' && preg_match('/^(sk|rk)_live_/', $key)
            && config('services.stripe.automatic_tax') && str_starts_with(self::returnUrl(), 'https://')) return 'live';

        return 'disabled';
    }

    public static function signature(string $payload, string $header): array
    {
        abort_if(strlen($payload) > 1048576 || self::mode() === 'disabled', 400);
        $parts = [];
        foreach (explode(',', $header) as $pair) {
            [$key, $value] = array_pad(explode('=', trim($pair), 2), 2, '');
            $parts[$key][] = $value;
        }
        $time = $parts['t'][0] ?? '';
        abort_unless(ctype_digit($time) && abs(now()->timestamp - (int) $time) <= 300, 400);
        $expected = hash_hmac('sha256', $time.'.'.$payload, (string) config('services.stripe.webhook_secret'));
        abort_unless(collect($parts['v1'] ?? [])->contains(fn ($candidate) => hash_equals($expected, $candidate)), 400);
        $event = json_decode($payload, true);
        abort_unless(is_array($event) && ($event['livemode'] ?? null) === (self::mode() === 'live'), 400);

        return $event;
    }

    public static function create(object $payment, string $title): array
    {
        $url = self::returnUrl();
        abort_unless(filter_var($url, FILTER_VALIDATE_URL) && preg_match('~^https?://[^/?#]+$~D', $url), 503, 'Configura el retorno de Stripe.');
        try {
            $response = self::client()->asForm()->withHeaders([
                'Idempotency-Key' => 'trazacost-'.$payment->checkout_key,
                'Stripe-Version' => '2026-11-18.endive',
            ])
                ->post('/checkout/sessions', [
                    ...($payment->installment ? ['customer_creation' => 'always',
                        'payment_intent_data' => ['setup_future_usage' => 'off_session']] : []),
                    'mode' => 'payment', 'allowed_payment_method_types' => ['card'],
                    'client_reference_id' => $payment->checkout_key,
                    'metadata' => ['gateway_key' => $payment->checkout_key],
                    'line_items' => [['quantity' => 1, 'price_data' => [
                        'currency' => strtolower($payment->currency), 'unit_amount' => (int) $payment->amount_cents,
                        'tax_behavior' => 'exclusive', 'product_data' => ['name' => mb_substr($title, 0, 100)],
                    ]]],
                    // Stripe expects literal true/false in form-encoded fields, not 1/0.
                    'automatic_tax' => ['enabled' => $payment->automatic_tax ? 'true' : 'false'],
                    'adaptive_pricing' => ['enabled' => 'false'],
                    'success_url' => $url.'/?cobro=verificar&solicitud='.$payment->request_id,
                    'cancel_url' => $url.'/?cobro=cancelado&solicitud='.$payment->request_id,
                    'expires_at' => strtotime((string) $payment->created_at) + 3600,
                ]);
        } catch (ConnectionException) {
            abort(503, 'Stripe no respondió. Vuelve a intentar con la misma solicitud.');
        }
        abort_unless($response->successful(), 503, 'Stripe no pudo preparar el cobro. Si persiste, solicita una revisión.');
        return $response->json();
    }

    public static function retrieve(string $session): array
    {
        abort_unless(preg_match('/^cs_(?:test|live)_[A-Za-z0-9_]{3,180}$/D', $session), 400);
        return self::read('/checkout/sessions/'.$session, ['expand' => ['payment_intent.latest_charge.balance_transaction']]);
    }

    public static function read(string $path, array $query = []): array
    {
        try {
            $response = self::client()->get($path, $query);
        } catch (ConnectionException) {
            abort(503, 'Stripe no respondió a la verificación.');
        }
        abort_unless($response->successful(), 503, 'No se pudo verificar el cobro con Stripe.');
        return $response->json();
    }

    public static function checkoutUrl(array $session): string
    {
        $url = (string) ($session['url'] ?? '');
        $parts = parse_url($url);
        abort_unless(($parts['scheme'] ?? null) === 'https' && ($parts['host'] ?? null) === 'checkout.stripe.com'
            && ! isset($parts['user']) && ! isset($parts['port']), 503, 'No se recibió un enlace de pago válido.');
        return $url;
    }

    public static function testPost(string $path, array $data, string $key): string
    {
        abort_unless(self::mode() === 'test', 403);
        $response = self::client()->asForm()->withHeaders(['Idempotency-Key' => $key,
            'Stripe-Version' => '2025-09-30.clover'])->post($path, $data);
        abort_unless($response->successful() && $response->json('id'), 503, 'No se pudo programar el plan de prueba.');
        return $response->json('id');
    }

    private static function client(): PendingRequest
    {
        abort_if(self::mode() === 'disabled', 503, 'Pasarela aún no habilitada.');

        return Http::baseUrl('https://api.stripe.com/v1')->withBasicAuth((string) config('services.stripe.key'), '')
            ->acceptJson()->withoutRedirecting()->timeout(7);
    }

    private static function returnUrl(): string
    {
        return rtrim((string) config('services.stripe.return_url'), '/');
    }
}
