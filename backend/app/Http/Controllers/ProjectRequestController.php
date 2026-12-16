<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Project;
use App\Models\User;
use App\Support\PaymentCurrency;
use App\Support\ProjectReferences;
use App\Support\RequestCompensation;
use App\Support\ProjectTracking as Tracking;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class ProjectRequestController extends Controller
{
    private const MANAGEMENT = ['administrador', 'gestor'];

    private const STAFF = ['usuario', 'colaborador'];

    private const STEPS = [
        'review' => [self::MANAGEMENT, ['submitted', 'reviewing', 'changes']],
        'quote' => [self::STAFF, ['reviewing', 'changes']],
        'publish' => [self::MANAGEMENT, ['draft']],
        'respond' => [['cliente'], ['sent']],
        'assign' => [['administrador'], ['accepted', 'assigned']],
        'start' => [self::MANAGEMENT, ['assigned']],
        'renew' => [self::MANAGEMENT, ['draft', 'sent', 'accepted', 'assigned']],
    ];

    public function index(Request $request): JsonResponse
    {
        $actor = $request->user();
        $client = $actor->role === 'cliente';
        $management = in_array($actor->role, self::MANAGEMENT, true);
        $query = DB::table('project_requests as r')->join('customers as c', 'r.customer_id', '=', 'c.id')
            ->leftJoin('users as u', 'r.estimator_id', '=', 'u.id')
            ->where('c.active', true)->orderByDesc('r.updated_at')->orderByDesc('r.id');
        if ($client) {
            $query->where('r.client_id', $actor->id)->where('r.customer_id', $actor->customer_id);
        } elseif (! $management) {
            $query->where('r.estimator_id', $actor->id);
        } elseif ($actor->role === 'gestor') {
            $query->where(fn ($q) => $q->whereNull('r.instant_key')->orWhere('r.manager_id', $actor->id));
        }
        $rows = $query->get(['r.id', 'r.title', 'r.brief', 'r.desired_on', 'r.payment_currency', 'r.status', 'r.revision', 'r.project_id', 'r.instant_payment', 'r.manager_id', 'r.team', 'c.name as customer', 'u.name as estimator']);
        $quoteFields = ['id', 'request_id', 'version', 'status', 'scope', 'amount_cents', 'currency',
            'rate_units', 'mxn_cents', 'delivery_on', 'feedback', 'decided_at'];
        if (! $client) {
            $quoteFields[] = 'base_mxn_cents';
        }
        $quotes = DB::table('project_quotes')->whereIn('request_id', $rows->pluck('id'))
            ->when($client, fn ($q) => $q->whereNotNull('sent_at'))
            ->orderByDesc('version')->get($quoteFields)->groupBy('request_id');
        $privatePlans = $actor->role === 'administrador'
            ? DB::table('request_compensation_plans')->whereIn('request_id', $rows->where('status', 'assigned')->pluck('id'))
                ->get(['request_id', 'user_id', 'hours_hundredths', 'hourly_cents'])->groupBy('request_id')
            : collect();
        foreach ($rows as $row) {
            $row->quotes = $quotes->get($row->id, []);
            if ($actor->role === 'administrador') {
                $row->private_pay_plan = $privatePlans->get($row->id, []);
            }
            if ($client && $row->status === 'draft') {
                $row->status = 'reviewing';
            }
            $row->manager_assigned = $row->manager_id !== null;
            $row->team = $management ? json_decode($row->team ?? '[]', true) : [];
            if ($client || ! $management) {
                unset($row->manager_id);
            }
            if (! $client && ! $management) {
                $row->project_id = null;
            }
        }
        $candidates = $management ? User::whereIn('role', self::STAFF)->where('active', true)->orderBy('name')->get(['id', 'name']) : [];

        $managers = $actor->role === 'administrador'
            ? User::where('role', 'gestor')->where('active', true)->orderBy('name')->get(['id', 'name']) : [];

        return response()->json(['requests' => $rows, 'candidates' => $candidates, 'managers' => $managers, 'today' => today()->toDateString()])->header('Cache-Control', 'no-store');
    }

    public function store(Request $request): JsonResponse
    {
        $actor = $request->user();
        abort_unless(Customer::whereKey($actor->customer_id)->where('active', true)->exists(), 403, 'Se necesita una cuenta de cliente activa.');
        $fields = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'brief' => ['required', 'string', 'max:4000'],
            'payment_currency' => ['required', Rule::in(PaymentCurrency::CODES)],
            'desired_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
        ]);
        $id = DB::transaction(function () use ($request, $fields, $actor): int {
            $id = DB::table('project_requests')->insertGetId($fields + [
                'customer_id' => $actor->customer_id, 'client_id' => $actor->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            ProjectReferences::append($request, $id, null, false);

            return $id;
        });

        return response()->json(['id' => $id], 201);
    }

    public function transition(Request $request, int $id, string $step): JsonResponse
    {
        $actor = $request->user();
        [$roles,$states] = self::STEPS[$step];
        abort_unless(in_array($actor->role, $roles, true), 403);
        $request->validate(['revision' => ['required', 'integer', 'min:0']]);

        return DB::transaction(function () use ($actor, $request, $id, $step, $states): JsonResponse {
            $query = DB::table('project_requests')->where('id', $id);
            $row = (clone $query)->lockForUpdate()->first();
            abort_unless($row, 404);
            abort_if($row->instant_payment !== null, 409, 'La cotización de prueba no inicia un proyecto real.');
            if ($step === 'respond') {
                abort_unless($row->client_id === $actor->id && $row->customer_id === $actor->customer_id, 403);
            }
            if ($step === 'quote') {
                abort_unless($row->estimator_id === $actor->id, 403);
            }
            abort_unless(Customer::whereKey($row->customer_id)->where('active', true)->lockForUpdate()->first(), 403);
            abort_unless(in_array($row->status, $states, true) && $row->revision === $request->integer('revision'), 409, 'La solicitud cambió. Actualiza la lista.');
            $quote = DB::table('project_quotes')->where('request_id', $id)->orderByDesc('version')->first();
            if (in_array($step, ['publish', 'assign', 'start', 'renew'], true)) {
                $expired = $quote->delivery_on < today()->toDateString();
                abort_unless($expired === ($step === 'renew'), 409, 'Verifica la fecha de entrega y actualiza la lista.');
            }
            $fields = match ($step) {
                'review' => $this->review($request, $row),
                'quote' => $this->quote($request, $row, ($quote->version ?? 0) + 1),
                'publish' => $this->updateQuote($quote, ['status' => 'sent', 'sent_at' => now(), 'published_by' => $actor->id]),
                'respond' => $this->respond($request, $quote),
                'assign' => $this->assign($request, $row->id),
                'start' => $this->start($actor, $row, $quote),
                'renew' => ['status' => 'reviewing', 'team' => null, 'assigned_by' => null, 'assigned_at' => null],
            };
            if ($step === 'renew') {
                RequestCompensation::clear($id);
            }
            $query->update($fields + ['revision' => $row->revision + 1, 'updated_at' => now()]);

            return response()->json(['id' => $id, 'status' => $fields['status'], 'project_id' => $fields['project_id'] ?? null]);
        }, 3);
    }

    private function checkStaff(array $ids): void
    {
        $active = User::whereIn('role', self::STAFF)->where('active', true)->whereIn('id', $ids)->lockForUpdate()->pluck('id');
        abort_unless($active->count() === count($ids), 422, 'Selecciona integrantes activos del equipo.');
    }

    private function review(Request $request, object $row): array
    {
        $request->validate(['estimator_id' => ['required', 'integer']]);
        $id = $request->integer('estimator_id');
        $this->checkStaff([$id]);

        return ['status' => $row->status === 'changes' ? 'changes' : 'reviewing', 'estimator_id' => $id, 'manager_id' => $request->user()->id, 'reviewed_at' => now()];
    }

    private function quote(Request $request, object $row, int $version): array
    {
        $currency = $row->payment_currency;
        $data = $request->validate([
            'amount' => ['prohibited'], 'currency' => ['prohibited'],
            'base_amount_mxn' => ['required', 'numeric', 'gt:0', 'regex:/^\d{1,10}(?:\.\d{1,2})?$/D'],
            'exchange_rate' => [Rule::excludeIf($currency === 'MXN'), 'required', 'numeric', 'gt:0', 'regex:/^\d{1,3}(?:\.\d{1,6})?$/D'],
            'delivery_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'scope' => ['required', 'string', 'max:4000'],
        ], attributes: ['base_amount_mxn' => 'precio base en pesos', 'exchange_rate' => 'tipo de cambio']);
        $base = Tracking::scaled($data['base_amount_mxn'], 2);
        $rate = $currency === 'MXN' ? Tracking::RATE_SCALE : Tracking::scaled($data['exchange_rate'], 6);
        $amount = PaymentCurrency::fromPesos($base, $rate);
        if ($amount < 1 || $amount > PaymentCurrency::MAX_CENTS) {
            throw ValidationException::withMessages(['base_amount_mxn' => 'Con ese tipo de cambio el importe no cabe en la moneda elegida. Revisa el precio base y el tipo de cambio.']);
        }
        $mxn = PaymentCurrency::toPesos($amount, $rate);
        DB::table('project_quotes')->insert([
            'request_id' => $row->id, 'author_id' => $request->user()->id, 'version' => $version,
            'scope' => $data['scope'], 'delivery_on' => $data['delivery_on'], 'amount_cents' => $amount,
            'currency' => $currency, 'rate_units' => $rate, 'mxn_cents' => $mxn, 'base_mxn_cents' => $base,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return ['status' => 'draft'];
    }

    private function updateQuote(object $quote, array $fields): array
    {
        DB::table('project_quotes')->where('id', $quote->id)->update($fields + ['updated_at' => now()]);

        return ['status' => $fields['status']];
    }

    private function respond(Request $request, object $quote): array
    {
        $data = $request->validate([
            'quote_id' => ['required', 'integer'], 'decision' => ['required', 'in:accepted,changes'],
            'feedback' => ['required_if:decision,changes', 'nullable', 'string', 'max:2000'],
        ]);
        abort_unless($quote->id === (int) $data['quote_id'] && $quote->status === 'sent', 409, 'La propuesta ya cambió.');
        $changes = $data['decision'] === 'changes';
        abort_if(! $changes && $quote->delivery_on < today()->toDateString(), 409, 'Solicita una nueva fecha de entrega.');

        return $this->updateQuote($quote, ['status' => $data['decision'], 'feedback' => $changes ? $data['feedback'] : null, 'decided_at' => now()]);
    }

    private function assign(Request $request, int $requestId): array
    {
        $data = $request->validate(['team' => ['required', 'array', 'list', 'min:1', 'max:100'], 'team.*' => ['integer', 'distinct']]);
        $ids = array_map('intval', $data['team']);
        $this->checkStaff($ids);

        RequestCompensation::capture($request, $requestId, $ids);

        return ['status' => 'assigned', 'team' => json_encode($ids, JSON_THROW_ON_ERROR), 'assigned_at' => now(), 'assigned_by' => $request->user()->id];
    }

    private function start(User $actor, object $row, object $quote): array
    {
        abort_unless($quote->status === 'accepted', 409);
        $ids = json_decode($row->team, true, flags: JSON_THROW_ON_ERROR);
        $this->checkStaff($ids);
        $project = new Project([
            'customer_id' => $row->customer_id, 'name' => $row->title, 'responsible' => $actor->name,
            'status' => 'active', 'start_date' => today(), 'delivery_date' => $quote->delivery_on,
        ]);
        $project->price_cents = $quote->mxn_cents ?? $quote->amount_cents;
        $project->save();
        DB::table('project_references')->where('request_id', $row->id)->update(['project_id' => $project->id]);
        Tracking::event($project, $actor, 'project.created', $project->only(Tracking::PROJECT_FIELDS));
        Tracking::event($project, $actor, 'request.started', [
            'request_id' => $row->id, 'client_id' => $row->client_id, 'manager_id' => $row->manager_id,
            'reviewed_at' => $row->reviewed_at, 'assigned_by' => $row->assigned_by, 'assigned_at' => $row->assigned_at,
            'quote' => (array) $quote,
        ]);
        foreach ($ids as $id) {
            DB::table('project_members')->insert(['project_id' => $project->id, 'user_id' => $id, 'created_at' => now()]);
            Tracking::event($project,$actor,'team.assigned',['user_id' => $id, 'assigned_by' => $row->assigned_by]);
        }

        RequestCompensation::activate($row->id, $project->id, $ids, $actor->id);

        return ['status' => 'started', 'project_id' => $project->id];
    }
}
