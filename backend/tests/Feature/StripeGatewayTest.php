<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class StripeGatewayTest extends TestCase
{
    use RefreshDatabase;

    private const API = 'https://api.stripe.com/v1/checkout/sessions';
    private const SESSION = 'cs_test_TRAZACOST42';
    private const SECRET = 'whsec_test';

    public function test_test_mode_reconciles_once_without_posting_accounting_movements(): void
    {
        [$client, $url, $quote, $project, $worker, $manager] = $this->scenario(active: true);
        $this->actingAs($this->client())->getJson($url)->assertNotFound();
        $this->actingAs($client)->postJson($url, ['quote_id' => $quote, 'amount' => '100.00'])
            ->assertSuccessful()->assertJsonPath('url', 'https://checkout.stripe.com/c/pay/'.self::SESSION);
        $this->webhook('bad', false)->assertStatus(400);
        $this->getJson($url)->assertJsonCount(1, 'payments');
        $this->webhook('charge_01')->assertSuccessful();
        $this->webhook('charge_01')->assertSuccessful();
        $this->getJson($url)
            ->assertJsonCount(1, 'payments')
            ->assertJsonPath('payments.0.status', 'paid')
            ->assertJsonPath('payments.0.mode', 'test')
            ->assertJsonPath('payments.0.project_movement_id', null);
        $this->actingAs($manager)->getJson("/api/projects/$project/gateway-payments")
            ->assertOk()->assertJsonCount(1, 'payments')
            ->assertJsonPath('payments.0.reconciliation_status', 'reconciled')
            ->assertJsonPath('payments.0.gross_settlement_cents', 10000)
            ->assertJsonPath('payments.0.fee_cents', 300)
            ->assertJsonPath('payments.0.net_cents', 9700);
        $this->assertDatabaseCount('project_movements', 0);
        $this->actingAs($worker)->getJson("/api/portal/projects/$project/my-pay")
            ->assertOk()->assertJsonPath('payment.available_cents', 0);
    }

    public function test_confirmed_live_mode_fixture_posts_once_even_when_stripe_retries(): void
    {
        [$client, $url, $quote, $project, $worker] = $this->scenario(active: true, live: true);
        $this->actingAs($client)->postJson($url, ['quote_id' => $quote, 'amount' => '100.00'])->assertSuccessful();
        $this->webhook('live_fixture', live: true)->assertSuccessful();
        $this->webhook('live_fixture', live: true)->assertSuccessful();
        Http::fake([
            'https://api.stripe.com/v1/payouts/po_testbank' => Http::response([
                'id' => 'po_testbank', 'livemode' => true, 'automatic' => true, 'status' => 'paid',
                'arrival_date' => now()->addDay()->timestamp, 'reconciliation_status' => 'completed',
            ]),
            'https://api.stripe.com/v1/balance_transactions*' => Http::response([
                'data' => [['id' => 'txn_trazacost42']], 'has_more' => false,
            ]),
        ]);
        $body = json_encode(['type' => 'payout.reconciliation_completed', 'livemode' => true,
            'data' => ['object' => ['id' => 'po_testbank']]], JSON_THROW_ON_ERROR);
        $time = time();
        $this->call('POST', '/api/webhooks/stripe', [], [], [], [
            'HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => "t=$time,v1=".hash_hmac('sha256', "$time.$body", self::SECRET),
        ], $body)->assertOk();
        $this->assertDatabaseHas('gateway_payments', ['payout_id' => 'po_testbank', 'payout_status' => 'paid', 'mode' => 'live']);
        $this->assertDatabaseCount('project_movements', 1);
        $this->assertDatabaseHas('project_movements', [
            'project_id' => $project, 'currency' => 'MXN', 'original_cents' => 10000,
            'kind' => 'payment', 'voided_at' => null,
        ]);
        $payment = $this->actingAs($worker)->getJson("/api/portal/projects/$project/my-pay")->assertOk()->json('payment');
        $this->assertGreaterThan(0, $payment['available_cents']);
    }

    public static function mismatches(): array
    {
        return ['currency' => ['usd', 10000], 'amount' => ['mxn', 9999]];
    }

    #[DataProvider('mismatches')]
    public function test_provider_currency_or_amount_mismatch_never_credits_payment(string $currency, int $amount): void
    {
        [$client, $url, $quote] = $this->scenario($currency, $amount);
        $this->actingAs($client)->postJson($url, ['quote_id' => $quote, 'amount' => '100.00'])->assertSuccessful();
        $this->webhook('wrong_amount')->assertUnprocessable();
        $this->getJson($url)->assertJsonCount(1, 'payments')->assertJsonMissing(['status' => 'paid']);
        $this->assertDatabaseCount('project_movements', 0);
    }

    public function test_installments_require_consent_and_credit_each_invoice_once(): void
    {
        [$client, $url, $quote] = $this->scenario();
        $this->actingAs($client);
        $total = $this->getJson($url)->assertJsonPath('can_plan', true)->json('quote_total_cents');
        $monthly = intdiv($total + 1, 3);
        $payload = ['quote_id' => $quote, 'installments' => true];
        $this->postJson($url, $payload)->assertUnprocessable();
        $this->postJson($url, $payload + ['consent' => false])->assertUnprocessable();
        $this->postJson($url, $payload + ['consent' => true])->assertOk();
        $first = \Illuminate\Support\Facades\DB::table('gateway_payments')->first();
        $this->assertSame($total - 2 * $monthly, $first->amount_cents);
        $this->webhook('first')->assertOk();
        $this->webhook('first')->assertOk();
        $this->getJson($url)->assertJsonPath('scheduled', true);
        $this->postJson($url, ['quote_id' => $quote])->assertConflict();
        foreach (['in_2', 'in_2', 'in_3'] as $id) {
            $invoice = ['id' => $id, 'currency' => 'mxn', 'customer' => 'cus_test', 'amount_paid' => $monthly,
                'status' => 'paid', 'parent' => ['subscription_details' => ['metadata' => ['traza_plan' => $first->checkout_key]]]];
            $body = json_encode(['type' => 'invoice.paid', 'livemode' => false, 'data' => ['object' => $invoice]]);
            $time = time();
            $this->call('POST', '/api/webhooks/stripe', [], [], [], [
                'HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json',
                'HTTP_STRIPE_SIGNATURE' => "t=$time,v1=".hash_hmac('sha256', "$time.$body", self::SECRET),
            ], $body)->assertOk();
        }
        $this->getJson($url)->assertJsonCount(3, 'payments')->assertJsonPath('remaining_cents', 0);
        $this->assertDatabaseCount('project_movements', 0);
    }

    private function scenario(string $currency = 'mxn', int $amount = 10000, bool $active = false, bool $live = false): array
    {
        config(['services.stripe' => ['key' => $live ? 'sk_live_fixture' : 'sk_test_abc', 'webhook_secret' => self::SECRET,
            'mode' => $live ? 'live' : 'test', 'return_url' => 'https://trazacost.example.test', 'automatic_tax' => $live]]);
        $session = $live ? 'cs_live_TRAZACOST42' : self::SESSION;
        $reference = null;
        Http::fake([
            'https://api.stripe.com/v1/products' => Http::response(['id' => 'prod_fake']),
            'https://api.stripe.com/v1/subscription_schedules' => Http::response(['id' => 'sub_sched_fake']),
            self::API => function ($request) use (&$reference, $session, $live) {
                $reference = $request['client_reference_id'];
                return Http::response(['id' => $session, 'url' => 'https://checkout.stripe.com/c/pay/'.$session,
                    'status' => 'open', 'livemode' => $live]);
            },
            self::API.'/*' => function () use (&$reference, $amount, $currency, $session, $live) {
                $plan = \Illuminate\Support\Facades\DB::table('gateway_payments')->where('installment', 1)->first();
                if ($plan) $amount = $plan->amount_cents;
                return Http::response([
                    'id' => $session, 'status' => 'complete', 'amount_total' => $amount,
                    'amount_subtotal' => $amount, 'currency' => $currency, 'mode' => 'payment',
                    'client_reference_id' => $reference, 'metadata' => ['gateway_key' => $reference],
                    'total_details' => ['amount_tax' => 0, 'amount_discount' => 0],
                    'payment_status' => 'paid', 'livemode' => $live,
                    'customer' => 'cus_test',
                    'payment_intent' => ['payment_method' => 'pm_test', 'id' => 'pi_trazacost42', 'status' => 'succeeded', 'amount_received' => $amount,
                        'currency' => $currency, 'latest_charge' => [
                            'created' => time(), 'id' => 'ch_trazacost42', 'paid' => true, 'captured' => true, 'currency' => $currency,
                            'amount' => $amount, 'amount_refunded' => 0, 'disputed' => false,
                            'balance_transaction' => ['id' => 'txn_trazacost42', 'amount' => $amount, 'fee' => 300,
                                'net' => $amount - 300, 'currency' => $currency, 'available_on' => now()->addDays(3)->timestamp],
                        ]],
                ]);
            },
        ]);
        $client = $this->client();
        $root = '/api/requests/automatic';
        $body = ['title' => 'Proyecto QA', 'brief' => 'Alcance del proyecto', 'payment_currency' => 'MXN', 'project_type' => 'portal'];
        $proof = $this->actingAs($client)->postJson("$root/preview", $body)->assertOk()->json('proof');
        $request = $this->postJson("$root/confirm", $body + ['proof' => $proof])->assertCreated()->json('id');
        $rows = $this->getJson('/api/requests')->assertOk()->json('requests');
        $quote = collect($rows)->firstWhere('id', $request)['quotes'][0]['id'];
        $project = null;
        $worker = null;
        $manager = null;
        if ($active) {
            $admin = User::factory()->create(['role' => 'administrador', 'active' => true]);
            $manager = User::factory()->create(['role' => 'gestor', 'active' => true]);
            $worker = User::factory()->create(['role' => 'colaborador', 'active' => true]);
            $this->actingAs($admin)->postJson("/api/requests/$request/deliver-manager", [
                'revision' => 0, 'manager_id' => $manager->id,
            ])->assertOk();
            $this->actingAs($manager)->postJson("/api/requests/$request/assign", [
                'revision' => 1, 'workers' => [
                    ['id' => $worker->id, 'areas' => ['análisis', 'frontend', 'backend', 'diseño', 'pruebas']],
                ],
            ])->assertOk();
            $project = $this->postJson("/api/requests/$request/start", ['revision' => 2])->assertOk()->json('project_id');
        }
        return [$client, "/api/requests/$request/payments", $quote, $project, $worker, $manager];
    }

    private function client(): User
    {
        $customer = Customer::create(['name' => 'Empresa QA', 'active' => true]);
        return User::factory()->create(['role' => 'cliente', 'active' => true, 'customer_id' => $customer->id]);
    }

    private function webhook(string $event, bool $valid = true, bool $live = false)
    {
        $body = json_encode(['id' => 'evt_'.$event, 'type' => 'checkout.session.completed',
            'livemode' => $live, 'data' => ['object' => ['id' => $live ? 'cs_live_TRAZACOST42' : self::SESSION]]], JSON_THROW_ON_ERROR);
        $time = time();
        $signature = hash_hmac('sha256', "$time.$body", $valid ? self::SECRET : 'incorrect');
        return $this->call('POST', '/api/webhooks/stripe', [], [], [], [
            'HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => "t=$time,v1=$signature",
        ], $body);
    }
}
