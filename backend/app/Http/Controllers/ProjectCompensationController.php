<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Support\CompensationRelease;
use App\Support\ProjectTracking;
use App\Support\RequestCompensation;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ProjectCompensationController extends Controller
{
    public function mine(Request $request, Project $project): JsonResponse
    {
        $id = $request->user()->id;
        abort_if($project->demo_manager_id !== null, 404);
        abort_unless(DB::table('project_members')->where('project_id', $project->id)->where('user_id', $id)->exists(), 404);
        $payment = $this->payments($project)->where('user_id', $id)->first(['amount_cents', 'paid_at']);

        return $this->privateResponse(['payment' => $payment ? (array) $payment
            + $this->amounts($project, $payment) : null]);
    }

    public function index(Project $project): JsonResponse
    {
        abort_if($project->demo_manager_id !== null || $project->delivery_manager_id !== null, 404);
        $workers = DB::table('project_members as m')->join('users as u', 'u.id', '=', 'm.user_id')
            ->leftJoin('project_compensations as p', function ($join) {
                $join->on('p.project_id', '=', 'm.project_id')->on('p.user_id', '=', 'm.user_id');
            })->where('m.project_id', $project->id)->where('u.active', true)
            ->whereIn('u.role', ['colaborador', 'usuario'])->orderBy('u.name')
            ->get(['u.id', 'u.name', 'p.amount_cents', 'p.revision', 'p.paid_at']);

        return $this->privateResponse(['workers' => $workers->map(fn ($worker) => (array) $worker + (
                $worker->amount_cents === null ? [] : $this->amounts($project, $worker)
            ))]);
    }

    public function save(Request $request, Project $project, int $member): JsonResponse
    {
        $data = $request->validate([
            'revision' => ['required', 'integer', 'min:0'],
            'action' => ['required', 'in:agree,paid'],
            'amount' => ['exclude_unless:action,agree', 'required', 'numeric', 'gt:0', 'regex:/^\d{1,8}(?:\.\d{1,2})?$/D'],
        ]);
        DB::transaction(function () use ($request, $project, $member, $data): void {
            $current = Project::lockForUpdate()->findOrFail($project->id);
            abort_if($current->demo_manager_id !== null || $current->delivery_manager_id !== null, 404);
            $assigned = DB::table('project_members as m')->join('users as u', 'u.id', '=', 'm.user_id')
                ->where('m.project_id', $project->id)->where('m.user_id', $member)
                ->where('u.active', true)->whereIn('u.role', ['colaborador', 'usuario'])->lockForUpdate()->first(['m.user_id']);
            abort_unless($assigned, 404);
            $payment = $this->payments($project)->where('user_id', $member)->lockForUpdate()->first();
            abort_if((int) ($payment->revision ?? 0) !== (int) $data['revision'], 409, 'El pago cambió. Actualiza el apartado y vuelve a revisar.');
            abort_if($payment?->paid_at, 409, 'El pago ya se registró como pagado.');
            abort_if($data['action'] === 'paid' && !$payment, 422, 'Primero registra el monto acordado.');
            DB::table('project_compensations')->updateOrInsert(['project_id' => $project->id, 'user_id' => $member], [
                'amount_cents' => $data['action'] === 'agree' ? ProjectTracking::scaled($data['amount'], 2) : $payment->amount_cents,
                'revision' => (int) $data['revision'] + 1,
                'paid_at' => $data['action'] === 'paid' ? now() : null,
                'updated_by' => $request->user()->id,
                'updated_at' => now(),
            ]);
        });

        return $this->index($project);
    }

    private function amounts(Project $project, object $payment): array
    {
        $amount = (int) $payment->amount_cents;
        if ($project->delivery_manager_id === null) {
            return CompensationRelease::forProject($project)->amounts($amount, (bool) $payment->paid_at);
        }

        $quote = DB::table('project_quotes as q')
            ->join('project_requests as r', 'q.request_id', '=', 'r.id')->where('r.project_id', $project->id)
            ->where('q.status', 'accepted')->orderByDesc('q.version')->first(['q.currency', 'q.rate_units', 'q.mxn_cents', 'r.automatic_key']);
        $release = CompensationRelease::forProject($project, (int) ($quote->mxn_cents ?? 0));
        $display = RequestCompensation::display($amount, $quote);
        $released = $release->amounts($display['agreed_cents'], (bool) $payment->paid_at);

        return $release->amounts($amount, (bool) $payment->paid_at) + $display + [
            'estimated' => $quote?->automatic_key !== null,
            'available_agreed_cents' => $released['available_cents'], 'unreleased_agreed_cents' => $released['unreleased_cents'],
        ];
    }

    private function payments(Project $project): Builder
    {
        return DB::table('project_compensations')->where('project_id', $project->id);
    }

    private function privateResponse(array $payload): JsonResponse
    {
        return response()->json($payload)->header('Cache-Control', 'private, no-store');
    }
}
