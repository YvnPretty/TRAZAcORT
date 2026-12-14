<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProjectBudgetVersionTest extends TestCase
{
    use RefreshDatabase;

    public function test_snapshot_preserves_currency_recargos_and_approval_baseline_after_changes(): void
    {
        $project = $this->project();
        $root = "/api/projects/{$project->id}";
        $gestor = $this->user('gestor');
        $project->forceFill(['manager_id' => $gestor->id])->save();
        $this->actingAs($gestor);
        $cost = $this->move($root, 'cost', ['currency' => 'USD', 'amount' => '100.50', 'exchange_rate' => '18.200000'])
            ->assertJsonPath('mxn_cents', 182910)->json('id');
        $this->move($root, 'surcharge', ['percent' => '10'])->assertJsonPath('mxn_cents', 18291);
        $this->move($root, 'invoice', ['currency' => 'MXN', 'amount' => '3500']);
        $this->move($root, 'payment', ['currency' => 'MXN', 'amount' => '1000']);

        $baseline = $this->postJson("$root/budget-versions", ['label' => 'Presupuesto aprobado', 'note' => 'Punto de partida'])
            ->assertCreated()->assertJsonPath('number', 1)->assertJsonPath('actor', $gestor->name)
            ->assertJsonPath('totals.total_cost', 201201)->assertJsonMissingPath('totals.invoiced')
            ->assertJsonCount(2, 'items')->json('id');
        $this->postJson("$root/movements/$cost/void", ['reason' => 'Cambio de alcance'])->assertOk();
        $this->move($root, 'cost', ['currency' => 'MXN', 'amount' => '500']);
        $this->actingAs($this->user('administrador'));
        $this->postJson("$root/budget-versions", ['label' => 'Ajuste de alcance'])
            ->assertCreated()->assertJsonPath('number', 2)->assertJsonPath('totals.total_cost', 68291);

        $this->getJson("$root/budget-versions")->assertOk()->assertJsonCount(2)->assertJsonPath('1.id', $baseline)
            ->assertJsonMissingPath('1.items');
        $this->getJson("$root/budget-versions/$baseline")->assertOk()->assertJsonPath('note', 'Punto de partida')
            ->assertJsonPath('totals.total_cost', 201201)->assertJsonPath('items.1.currency', 'USD')
            ->assertJsonPath('items.1.original_cents', 10050)->assertJsonPath('items.1.rate_units', 18200000)
            ->assertJsonPath('items.0.percent_units', 1000)->assertJsonPath('items.0.base_cents', 182910);
        $this->patchJson("$root/budget-versions/$baseline", ['label' => 'No se edita'])->assertMethodNotAllowed();
        $this->deleteJson("$root/budget-versions/$baseline")->assertMethodNotAllowed();
        $this->getJson("/api/audit/projects/{$project->id}")->assertOk()
            ->assertJsonPath('events.0.action', 'budget.version_saved')
            ->assertJsonPath('events.0.after.totals.total_cost', 68291);
    }

    public function test_only_financial_managers_read_and_create_versions_and_ids_are_scoped_to_projects(): void
    {
        $project = $this->project();
        $other = $this->project();
        $root = "/api/projects/{$project->id}/budget-versions";
        $this->getJson($root)->assertUnauthorized();
        $manager = $this->user('gestor');
        $project->forceFill(['manager_id' => $manager->id])->save();
        $this->actingAs($manager);
        $this->postJson($root, ['label' => ''])->assertUnprocessable()->assertJsonValidationErrors('label');
        $id = $this->postJson($root, ['label' => 'Inicial'])->assertCreated()->json('id');
        $this->getJson("/api/projects/{$other->id}/budget-versions/$id")->assertNotFound();
        foreach (['cliente', 'colaborador', 'auditor'] as $role) {
            $this->actingAs($this->user($role, $role === 'cliente' ? $project->customer_id : null));
            $this->getJson($root)->assertForbidden();
            $this->getJson("$root/$id")->assertForbidden();
            $this->postJson($root, ['label' => 'No permitido'])->assertForbidden();
        }
    }

    private function move(string $root, string $kind, array $data)
    {
        return $this->postJson("$root/movements", $data + [
            'kind' => $kind, 'occurred_on' => '2026-01-01', 'concept' => 'Partida de prueba',
        ])->assertCreated();
    }

    private function project(): Project
    {
        $customer = Customer::create(['name' => 'Cliente de prueba', 'phone' => '5550100200', 'active' => true]);

        return Project::create(['customer_id' => $customer->id, 'name' => 'Prueba', 'status' => 'active']);
    }

    private function user(string $role, ?int $customer = null): User
    {
        return User::factory()->create(['role' => $role, 'customer_id' => $customer, 'active' => true]);
    }
}
