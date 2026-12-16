<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class TestInstallments
{
    public static function schedule(int $id, array $session): void
    {
        $first = DB::table('gateway_payments')->find($id);
        if ($first->schedule_id || !$first->consented_at || $first->status !== 'paid'
            || $first->disputed || $first->refund_total_cents || $first->mode !== 'test') return;

        $customer = $session['customer'] ?? null;
        $intent = $session['payment_intent'];
        $method = $intent['payment_method'] ?? null;
        $time = $intent['latest_charge']['created'] ?? null;
        abort_unless($customer && $method && $time, 422);
        $key = $first->checkout_key;
        $product = StripeGateway::testPost('/products', ['name' => 'Proyecto #'.$first->request_id], 'product-'.$key);
        $schedule = StripeGateway::testPost('/subscription_schedules', [
            'customer' => $customer,
            'start_date' => Carbon::createFromTimestampUTC($time)->addMonthNoOverflow()->timestamp,
            'end_behavior' => 'cancel',
            'default_settings' => ['default_payment_method' => $method, 'collection_method' => 'charge_automatically'],
            'phases' => [[
                'metadata' => ['traza_plan' => $key],
                'duration' => ['interval' => 'month', 'interval_count' => 2],
                'items' => [['quantity' => 1, 'price_data' => [
                    'currency' => strtolower($first->currency), 'product' => $product,
                    'unit_amount' => self::monthly($first), 'recurring' => ['interval' => 'month'],
                ]]],
            ]],
        ], 'schedule-'.$key);
        DB::table('gateway_payments')->where('id', $id)->whereNull('schedule_id')->update([
            'schedule_id' => $schedule, 'stripe_customer' => $customer, 'updated_at' => now(),
        ]);
    }

    private static function monthly(object $first): int
    {
        $total = DB::table('project_quotes')->where('id', $first->quote_id)->value('amount_cents');
        return intdiv($total + 1, 3);
    }

    public static function invoice(array $invoice): void
    {
        $details = $invoice['parent']['subscription_details'] ?? $invoice['subscription_details'] ?? [];
        $key = $details['metadata']['traza_plan'] ?? null;
        if (!$key) return;

        DB::transaction(function () use ($invoice, $key) {
            $first = DB::table('gateway_payments')->where('checkout_key', $key)->where('mode', 'test')
                ->where('installment', 1)->lockForUpdate()->first();
            if (!$first || !$first->schedule_id) return;
            $monthly = self::monthly($first);
            abort_unless(($invoice['status'] ?? null) === 'paid' && !empty($invoice['id'])
                && ($invoice['customer'] ?? null) === $first->stripe_customer
                && ($invoice['currency'] ?? null) === strtolower($first->currency)
                && ($invoice['amount_paid'] ?? null) === $monthly, 422);
            if (DB::table('gateway_payments')->where('invoice_id', $invoice['id'])->exists()) return;
            $number = DB::table('gateway_payments')->where('schedule_id', $first->schedule_id)->count() + 1;
            abort_if($number > 3, 409);
            DB::table('gateway_payments')->insert([
                'request_id' => $first->request_id, 'quote_id' => $first->quote_id,
                'checkout_key' => (string) Str::uuid(), 'installment' => $number,
                'schedule_id' => $first->schedule_id, 'invoice_id' => $invoice['id'],
                'mode' => 'test', 'status' => 'paid', 'currency' => $first->currency,
                'amount_cents' => $monthly, 'rate_units' => $first->rate_units,
                'confirmed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }, 3);
    }
}
