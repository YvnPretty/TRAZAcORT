<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\User;
use App\Support\TrialProjectStart;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class TrialTeamController extends Controller
{
    public function __invoke(Request $request, int $id, string $step): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor->role === ($step === 'manager' ? 'administrador' : 'gestor'), 403);
        $request->validate(['revision' => ['required', 'integer', 'min:0']]);

        return DB::transaction(function () use ($request, $actor, $id, $step): JsonResponse {
            $query = DB::table('project_requests')->where('id', $id)->whereNotNull('instant_key');
            $row = (clone $query)->lockForUpdate()->first();
            abort_unless($row, 404);
            if ($step !== 'manager') {
                abort_unless((int) $row->manager_id === $actor->id, 403);
            }
            abort_unless(Customer::whereKey($row->customer_id)->where('active', true)->lockForUpdate()->first(), 403);
            abort_unless($row->instant_payment === 'simulated', 409, 'Primero debe quedar registrado el pago de prueba.');
            abort_unless($row->revision === $request->integer('revision') && ! $row->project_id, 409, 'La solicitud cambió. Actualiza la lista.');

            $fields = match ($step) {
                'manager' => $this->manager($request),
                'team' => $this->team($request),
                'start' => $this->start($row, $actor),
            };
            $query->update($fields + ['revision' => $row->revision + 1, 'updated_at' => now()]);

            return response()->json(['id' => $id, 'status' => $fields['status'], 'project_id' => $fields['project_id'] ?? null]);
        }, 3);
    }

    private function manager(Request $request): array
    {
        $request->validate(['manager_id' => ['required', 'integer', 'min:1']]);
        $id = $request->integer('manager_id');
        abort_unless(User::whereKey($id)->where('role', 'gestor')->where('active', true)->lockForUpdate()->first(), 422, 'Selecciona un gestor activo.');

        return ['status' => 'accepted', 'manager_id' => $id, 'team' => null,
            'assigned_by' => null, 'assigned_at' => null, 'trial_manager_assigned_by' => $request->user()->id, 'reviewed_at' => now()];
    }

    private function team(Request $request): array
    {
        $data = $request->validate(['team' => ['required', 'array', 'list', 'min:1', 'max:100'], 'team.*' => ['integer', 'min:1', 'distinct']]);
        $ids = array_map('intval', $data['team']);
        TrialProjectStart::checkTeam($ids);

        return ['status' => 'assigned', 'team' => json_encode($ids, JSON_THROW_ON_ERROR),
            'assigned_by' => $request->user()->id, 'assigned_at' => now()];
    }

    private function start(object $row, User $manager): array
    {
        abort_unless($row->status === 'assigned', 409, 'Primero guarda el equipo.');

        return ['status' => 'started', 'project_id' => TrialProjectStart::create($row, $manager)];
    }
}
