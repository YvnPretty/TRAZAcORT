<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Project;
use App\Models\User;
use App\Support\AutomaticDelivery;
use App\Support\GatewayLedger;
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
        'deliver-manager' => [['administrador'], ['accepted', 'assigned']],
        'assign' => [['gestor'], ['accepted', 'assigned']],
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
            $query->where(fn ($q) => $q->where(fn ($formal) => $formal->whereNull('r.instant_key')->where(fn ($scope) => $scope->where('r.delivery_manager_id', $actor->id)->orWhere(fn ($pending) => $pending->whereNull('r.delivery_manager_id')->whereNotIn('r.status', ['accepted', 'assigned', 'started']))))->orWhere(fn ($demo) => $demo->whereNotNull('r.instant_key')->where('r.manager_id', $actor->id)));
        }
        $rows = $query->get(['r.id', 'r.title', 'r.brief', 'r.desired_on', 'r.payment_currency', 'r.status', 'r.revision', 'r.project_id', 'r.instant_payment', 'r.manager_id', 'r.delivery_manager_id', 'r.team', 'r.delivery_tasks', 'c.name as customer', 'u.name as estimator']);
        $quoteFields = ['id', 'request_id', 'version', 'status', 'scope', 'amount_cents', 'currency',
            'rate_units', 'mxn_cents', 'delivery_on', 'feedback', 'decided_at', 'rate_on', 'work_catalog'];
        if (! $client) {
            $quoteFields[] = 'base_mxn_cents';
        }
        $quotes = DB::table('project_quotes')->whereIn('request_id', $rows->pluck('id'))
            ->when($client, fn ($q) => $q->whereNotNull('sent_at'))
            ->orderByDesc('version')->get($quoteFields)->groupBy('request_id');
        foreach ($rows as $row) {
            $row->quotes = $quotes->get($row->id, []);
            $row->quoted_work = [];
            foreach ($row->quotes as $i => $quote) {
                if ($i === 0 && $quote->work_catalog) {
                    $row->quoted_work = array_map(fn ($task) => array_diff_key($task, ['rate' => true]),
                        json_decode($quote->work_catalog, true, flags: JSON_THROW_ON_ERROR));
                }
                unset($quote->work_catalog);
            }
            $row->delivery_tasks = $management ? json_decode($row->delivery_tasks ?? '[]', true, flags: JSON_THROW_ON_ERROR) : [];
            if ($client && $row->status === 'draft') {
                $row->status = 'reviewing';
            }
            $row->manager_assigned = $row->manager_id !== null;
            $row->delivery_manager_assigned = $row->delivery_manager_id !== null;
            if (! $management) unset($row->delivery_manager_id);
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
            if (in_array($step, ['assign', 'start'], true) || ($actor->role === 'gestor' && $row->delivery_manager_id)) {
                abort_unless($actor->role === 'gestor' && (int) $row->delivery_manager_id === $actor->id, 403);
            }
            abort_unless(Customer::whereKey($row->customer_id)->where('active', true)->lockForUpdate()->first(), 403);
            abort_unless(in_array($row->status, $states, true) && $row->revision === $request->integer('revision'), 409, 'La solicitud cambió. Actualiza la lista.');
            $quote = DB::table('project_quotes')->where('request_id', $id)->orderByDesc('version')->first();
            if (in_array($step, ['publish', 'deliver-manager', 'assign', 'start', 'renew'], true)) {
                abort_if($step === 'renew' && $quote->work_catalog, 409, 'El cliente debe solicitar una nueva cotización automática.');
                $expired = $quote->delivery_on < today()->toDateString();
                abort_unless($expired === ($step === 'renew'), 409, 'Verifica la fecha de entrega y actualiza la lista.');
            }
            $fields = match ($step) {
                'review' => $this->review($request, $row),
                'quote' => $this->quote($request, $row, ($quote->version ?? 0) + 1),
                'publish' => $this->updateQuote($quote, ['status' => 'sent', 'sent_at' => now(), 'published_by' => $actor->id]),
                'respond' => $this->respond($request, $quote),
                'deliver-manager' => $this->deliveryManager($request, $row),
                'assign' => AutomaticDelivery::assign($request, $row, $quote),
                'start' => $this->start($actor, $row, $quote),
                'renew' => ['status' => 'reviewing', 'team' => null, 'delivery_tasks' => null, 'assigned_by' => null, 'assigned_at' => null],
            };
            if ($step === 'renew' || ($step === 'deliver-manager' && ! $row->delivery_tasks)) {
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

    private function deliveryManager(Request $request, object $row): array
    {
        $request->validate(['manager_id' => ['required', 'integer', 'min:1']]);
        $id = $request->integer('manager_id');
        abort_unless(User::whereKey($id)->where('role', 'gestor')->where('active', true)->lockForUpdate()->first(), 422, 'Selecciona un gestor activo.');

        $fields = ['delivery_manager_id' => $id, 'delivery_manager_assigned_by' => $request->user()->id];
        if ($row->delivery_tasks) return ['status' => $row->status] + $fields;

        return ['status' => 'accepted', 'team' => null, 'assigned_at' => null, 'assigned_by' => null] + $fields;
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
        abort_unless($row->delivery_tasks, 409, 'Primero asigna las tareas del equipo.');
        $project->delivery_manager_id = $row->delivery_manager_id;
        $project->price_cents = $quote->mxn_cents ?? $quote->amount_cents;
        $project->save();
        DB::table('project_references')->where('request_id', $row->id)->update(['project_id' => $project->id]);
        Tracking::event($project, $actor, 'project.created', $project->only(Tracking::PROJECT_FIELDS));
        Tracking::event($project, $actor, 'request.started', [
            'request_id' => $row->id, 'client_id' => $row->client_id, 'manager_id' => $row->delivery_manager_id,
            'manager_assigned_by' => $row->delivery_manager_assigned_by, 'reviewed_at' => $row->reviewed_at, 'assigned_by' => $row->assigned_by, 'assigned_at' => $row->assigned_at,
            'quote' => array_diff_key((array) $quote, ['work_catalog' => true]),
        ]);
        foreach ($ids as $id) {
            DB::table('project_members')->insert(['project_id' => $project->id, 'user_id' => $id, 'created_at' => now()]);
            Tracking::event($project,$actor,'team.assigned',['user_id' => $id, 'assigned_by' => $row->assigned_by]);
        }

        AutomaticDelivery::openTasks($project, $actor, $row);
        RequestCompensation::activate($row->id, $project->id, $ids, $actor->id);
        GatewayLedger::onProjectStart($row->id, $project);

        return ['status' => 'started', 'project_id' => $project->id];
    }
}
