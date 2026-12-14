<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProjectTrackingTest extends TestCase
{
    use RefreshDatabase;

    public function test_money_is_converted_and_summarized_without_double_counting(): void
    {
        [$project] = $this->project('Own');
        $manager = $this->account('gestor');
        $project->forceFill(['manager_id' => $manager->id])->save();
        $this->actingAs($manager);
        $root = "/api/projects/{$project->id}";
        $payload = ['concept' => 'Referencia', 'occurred_on' => '2025-01-01'];
        $cost = $this->postJson("$root/movements", $payload + ['kind' => 'cost',
            'amount' => '100.25', 'currency' => 'USD', 'exchange_rate' => '19.125000'])
            ->assertCreated()->assertJsonPath('mxn_cents', 191728)->json('id');
        $this->postJson("$root/movements", $payload + ['kind' => 'surcharge', 'percent' => '10.50'])
            ->assertCreated()->assertJsonPath('base_cents', 191728)->assertJsonPath('mxn_cents', 20131);
        foreach (['invoice' => '5000', 'advance' => '1000', 'payment' => '500'] as $kind => $amount) {
            $this->postJson("$root/movements", $payload + ['kind' => $kind, 'amount' => $amount, 'currency' => 'MXN'])
                ->assertCreated()->assertJsonPath('rate_units', 1000000);
        }
        $this->postJson("$root/movements", $payload + ['kind' => 'cost', 'amount' => '1', 'currency' => 'EUR'])
            ->assertUnprocessable()->assertJsonValidationErrors('exchange_rate');
        $this->getJson("$root/details")->assertOk()->assertJsonPath('totals.total_cost', 211859)
            ->assertJsonPath('totals.invoiced', 500000)->assertJsonPath('totals.collected', 150000)
            ->assertJsonPath('totals.balance', 350000);
        $this->postJson("$root/movements/$cost/void", ['reason' => 'Registro incorrecto'])->assertOk();
        $this->postJson("$root/movements/$cost/void", ['reason' => 'Repetido'])->assertConflict();
        $this->getJson("$root/details")->assertJsonPath('totals.cost', 0);
        $this->getJson("/api/audit/projects/{$project->id}")->assertOk()->assertJsonCount(6, 'events')
            ->assertJsonPath('events.0.action', 'movement.voided')
            ->assertJsonPath('events.0.actor', $manager->name)->assertJsonPath('events.0.before.voided_at', null)
            ->assertJsonPath('events.0.after.void_reason', 'Registro incorrecto');
    }

    public function test_customer_sees_only_own_tracking_and_billing_and_auditor_cannot_edit(): void
    {
        [$own, $customer] = $this->project('Own');
        [$other] = $this->project('Other');
        $root = "/api/projects/{$own->id}";
        $manager = $this->account('gestor');
        $own->forceFill(['manager_id' => $manager->id])->save();
        $this->actingAs($manager);
        $stage = ['title' => 'Entrega del diseño', 'status' => 'active', 'planned_hours' => 15];
        $id = $this->postJson("$root/milestones", $stage)->assertCreated()->json('id');
        $this->patchJson("/api/projects/{$other->id}/milestones/$id", $stage)->assertNotFound();
        $this->patchJson("$root/milestones/$id", ['status' => 'completed'] + $stage)
            ->assertUnprocessable()->assertJsonValidationErrors('completed_on');
        $this->patchJson("$root/milestones/$id", ['status' => 'completed', 'completed_on' => '2025-01-01'] + $stage)->assertOk();
        foreach (['invoice', 'cost'] as $kind) {
            $this->postJson("$root/movements", ['kind' => $kind, 'amount' => '20.00', 'currency' => 'MXN',
                'concept' => 'Nota interna', 'occurred_on' => '2025-01-01'])->assertCreated();
        }
        $this->actingAs($this->account('cliente', $customer->id));
        $this->getJson("/api/portal/projects/{$own->id}")->assertOk()->assertJsonPath('milestones.0.status', 'completed')
            ->assertJsonMissingPath('milestones.0.planned_hours')->assertJsonMissingPath('totals.cost')
            ->assertJsonCount(1, 'movements')->assertJsonMissingPath('movements.0.concept');
        $this->getJson("/api/portal/projects/{$other->id}")->assertNotFound();
        $this->getJson("$root/details")->assertForbidden();
        $this->getJson("/api/audit/projects/{$own->id}")->assertForbidden();

        $this->actingAs($this->account('auditor'));
        $this->getJson('/api/audit/projects')->assertOk();
        $this->getJson("/api/audit/projects/{$own->id}")->assertOk();
        $this->postJson("$root/milestones", $stage)->assertForbidden();
        $this->getJson('/api/customers')->assertForbidden();
    }

    private function project(string $name): array
    {
        $customer = Customer::create(['name' => $name, 'phone' => '5550100200', 'active' => true]);

        return [Project::create(['customer_id' => $customer->id, 'name' => $name, 'status' => 'active']), $customer];
    }

    private function account(string $role, ?int $customer = null): User
    {
        return User::factory()->create(['role' => $role, 'active' => true, 'customer_id' => $customer]);
    }
}
