<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Support\InstantQuote;
use App\Support\InstantQuoteInput;
use App\Support\ProjectReferences;
use App\Support\OfficialQuoteRate;
use App\Support\PaymentCurrency;
use App\Support\QuotedWork;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class InstantRequestController extends Controller
{
    public function preview(Request $request): JsonResponse
    {
        return $this->price($request, false);
    }

    public function formalPreview(Request $request): JsonResponse
    {
        return $this->price($request, true);
    }

    private function price(Request $request, bool $formal): JsonResponse
    {
        [$data, $digest] = InstantQuoteInput::validate($request);
        abort_unless(Customer::whereKey($request->user()->customer_id)->where('active', true)->exists(), 403);
        $quote = InstantQuote::calculate($data['project_type'], $data['features'], $data['payment_currency']);
        if ($formal) {
            $rate = OfficialQuoteRate::for($quote['currency']);
            $quote['rate_units'] = $rate['units'];
            $quote['rate_on'] = $rate['date'];
            $quote['amount_cents'] = PaymentCurrency::fromPesos($quote['base_mxn_cents'], $rate['units']);
            $quote['mxn_cents'] = PaymentCurrency::toPesos($quote['amount_cents'], $rate['units']);
            $quote['demo'] = false;
            $quote['work_catalog'] = QuotedWork::catalog($data['project_type'], $data['features']);
            $quote['delivery_on'] = $data['desired_on'] ?? today()->addDays(30)->toDateString();
        }
        $proof = Crypt::encryptString(json_encode([
            'user' => $request->user()->id, 'customer' => $request->user()->customer_id, 'digest' => $digest,
            'formal' => $formal, 'expires' => now()->addMinutes(30)->timestamp, 'key' => (string) Str::uuid(), 'quote' => $quote,
        ], JSON_THROW_ON_ERROR));
        unset($quote['base_mxn_cents']);
        if ($formal) $quote['work_catalog'] = array_map(fn ($t) => ['title' => $t['title'], 'hours' => $t['hours']], $quote['work_catalog']);

        return response()->json(['quote' => $quote, 'proof' => $proof])->header('Cache-Control', 'no-store');
    }

    public function accept(Request $request): JsonResponse
    {
        return $this->persist($request, false);
    }

    public function confirm(Request $request): JsonResponse
    {
        return $this->persist($request, true);
    }

    private function persist(Request $request, bool $formal): JsonResponse
    {
        [$data, $digest] = InstantQuoteInput::validate($request);
        $actor = $request->user();
        $token = $request->validate(['proof' => ['required', 'string', 'max:20000']])['proof'];
        try {
            $proof = json_decode(Crypt::decryptString($token), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            abort(422, 'Vuelve a calcular la cotización.');
        }
        abort_unless($proof['user'] === $actor->id && $proof['customer'] === $actor->customer_id, 403);
        abort_unless($proof['expires'] >= now()->timestamp && hash_equals($proof['digest'], $digest), 422, 'La solicitud cambió o la cotización venció. Vuelve a calcularla.');
        abort_unless(($proof['formal'] ?? false) === $formal, 422, 'Vuelve a calcular la cotización.');
        $quote = $proof['quote'];
        $key = $formal ? 'automatic_key' : 'instant_key';

        [$id, $created] = DB::transaction(function () use ($request, $data, $actor, $proof, $quote, $formal, $key): array {
            abort_unless(Customer::whereKey($actor->customer_id)->where('active', true)->lockForUpdate()->first(), 403);
            $id = DB::table('project_requests')->where('client_id', $actor->id)->where($key, $proof['key'])->value('id');
            if ($id !== null) {
                return [$id, false];
            }
            $time = now();
            $id = DB::table('project_requests')->insertGetId([
                'title' => $data['title'], 'brief' => $data['brief'],
                'desired_on' => $data['desired_on'] ?? null, 'payment_currency' => $quote['currency'],
                'customer_id' => $actor->customer_id, 'client_id' => $actor->id,
                'status' => 'accepted', $key => $proof['key'], 'instant_payment' => $formal ? null : 'pending',
                'created_at' => $time, 'updated_at' => $time,
            ]);
            ProjectReferences::append($request, $id, null, false);
            DB::table('project_quotes')->insert([
                'request_id' => $id, 'author_id' => $actor->id, 'version' => 1, 'status' => 'accepted',
                'scope' => ($formal ? 'Cotización aceptada: ' : 'Cotización de prueba: ').$quote['project_type'].'. Horas estimadas: '.$quote['hours'].'. Opciones: '.($quote['features'] ? implode(', ', $quote['features']) : 'paquete base').'.',
                'delivery_on' => $quote['delivery_on'] ?? $data['desired_on'] ?? today()->addDays(30)->toDateString(),
                'rate_on' => $quote['rate_on'] ?? null,
                'work_catalog' => $formal ? json_encode($quote['work_catalog'], JSON_THROW_ON_ERROR) : null,
                'sent_at' => $time, 'decided_at' => $time, 'created_at' => $time, 'updated_at' => $time,
            ] + array_intersect_key($quote, array_flip(['amount_cents', 'currency', 'rate_units', 'mxn_cents', 'base_mxn_cents'])));

            return [$id, true];
        }, 3);

        return response()->json(['id' => $id], $created ? 201 : 200);
    }

    public function simulate(Request $request, int $id): JsonResponse
    {
        $actor = $request->user();
        abort_unless(Customer::whereKey($actor->customer_id)->where('active', true)->exists(), 403);
        $query = DB::table('project_requests')->where('id', $id)->where('customer_id', $actor->customer_id)
            ->where('client_id', $actor->id)->whereNotNull('instant_key');
        abort_unless($query->exists(), 404);
        $query->where('instant_payment', 'pending')->update(['instant_payment' => 'simulated', 'updated_at' => now()]);

        return response()->json(['status' => 'simulated', 'charged' => false]);
    }

}
