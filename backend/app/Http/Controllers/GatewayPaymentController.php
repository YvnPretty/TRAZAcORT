<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Project;
use App\Support\GatewayCheckout;
use App\Support\GatewaySync;
use App\Support\GatewayPayout;
use App\Support\ProjectAccess;
use App\Support\StripeGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class GatewayPaymentController extends Controller
{
    public function quote(Request $request, int $id): JsonResponse
    {
        return $this->summary($this->allowedRequest($request, $id), $request->user()->role !== 'cliente');
    }

    public function checkout(Request $request, int $id): JsonResponse
    {
        abort_unless($request->user()->role === 'cliente', 403);
        $row = $this->allowedRequest($request, $id);
        $data = $request->validate(['quote_id' => ['required', 'integer', 'min:1'],
            'installments' => ['sometimes', 'boolean'],
            'consent' => ['required_if:installments,true,1', 'accepted_if:installments,true,1'],
            'amount' => ['nullable', 'numeric', 'gt:0', 'regex:/^\d{1,7}(?:\.\d{1,2})?$/D']]);

        return response()->json(['url' => GatewayCheckout::open($row, (int) $data['quote_id'], $data['amount'] ?? null, $request->boolean('installments'))])
            ->header('Cache-Control', 'private, no-store');
    }

    public function project(Request $request, Project $project): JsonResponse
    {
        ProjectAccess::verify($request->user(), $project->id);
        $row = DB::table('project_requests')->where('project_id', $project->id)->whereNotNull('automatic_key')->first();
        if ($row && $request->user()->role === 'cliente') {
            abort_unless((int) $row->client_id === $request->user()->id, 404);
        }

        return $this->summary($row, $request->user()->role !== 'cliente');
    }

    public function reconcile(Request $request, Project $project, int $payment): JsonResponse
    {
        ProjectAccess::verify($request->user(), $project->id);
        $row = DB::table('gateway_payments as g')->join('project_requests as r', 'r.id', '=', 'g.request_id')
            ->where('r.project_id', $project->id)->where('g.id', $payment)->first(['g.*']);
        abort_unless($row, 404);
        $input = $request->validate(['payout' => ['nullable', 'string', 'regex:/^po_[A-Za-z0-9_]{3,185}$/D']]);
        GatewaySync::reconcile($row);
        if ($input['payout'] ?? $row->payout_id) GatewayPayout::sync($input['payout'] ?? $row->payout_id);

        return $this->project($request, $project);
    }

    private function allowedRequest(Request $request, int $id): object
    {
        $user = $request->user();
        $row = DB::table('project_requests')->where('id', $id)->first();
        abort_unless($row && Customer::whereKey($row->customer_id)->where('active', true)->exists(), 404);
        abort_unless(match ($user->role) {
            'cliente' => (int) $row->client_id === $user->id && (int) $row->customer_id === (int) $user->customer_id,
            'administrador' => true,
            'gestor' => (int) $row->delivery_manager_id === $user->id,
            default => false,
        }, 404);

        return $row;
    }

    private function summary(?object $row, bool $internal): JsonResponse
    {
        $mode = StripeGateway::mode();
        $quote = $row ? GatewayCheckout::quote($row) : null;
        $remaining = $quote ? GatewayCheckout::remaining($row, $quote, $mode === 'test' ? 'test' : 'live') : null;
        $public = ['id', 'installment', 'mode', 'status', 'amount_cents', 'tax_cents', 'currency', 'refund_total_cents as refunded_cents', 'disputed'];
        $extra = ['session_id as reference', 'fee_cents', 'net_cents', 'gross_settlement_cents', 'settlement_currency',
            'available_on', 'project_movement_id', 'reconciliation_status', 'payout_id', 'payout_status', 'payout_arrival_on'];
        $payments = $quote ? DB::table('gateway_payments')->where('request_id', $row->id)
            ->when(! $internal, fn ($q) => $q->where('mode', $mode === 'test' ? 'test' : 'live'))
            ->orderByDesc('id')->limit(200)
            ->get($internal ? [...$public, ...$extra] : $public) : [];

        $first = collect($payments)->first(fn ($p) => $p->installment == 1 && $p->status === 'paid' && $p->mode === $mode);
        $scheduled = $first && DB::table('gateway_payments')->where('id', $first->id)->whereNotNull('schedule_id')->exists();

        return response()->json(['plan_active' => (bool) $first, 'scheduled' => $scheduled,
            'can_plan' => $mode === 'test' && !config('services.stripe.automatic_tax') && $quote
                && $remaining === (int) $quote->amount_cents && !collect($payments)->contains(fn ($p) =>
                    $p->mode === 'test' && !$p->installment && in_array($p->status, ['open','creating'])),
            'mode' => $mode, 'request_id' => $row->id ?? null,
            'quote_id' => $quote->id ?? null, 'can_checkout' => !$first && ! $internal && $quote && $mode !== 'disabled' && $remaining > 0
                && ($row->project_id || $quote->delivery_on >= today()->toDateString()),
            'currency' => $quote->currency ?? null, 'remaining_cents' => $remaining,
            'quote_total_cents' => $quote->amount_cents ?? null, 'payments' => $payments,
        ])->header('Cache-Control', 'private, no-store');
    }
}
