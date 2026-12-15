<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ProjectCompensationTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_session_is_required_to_view_a_payment(): void
    {
        $this->getJson('/api/portal/projects/1/my-pay')->assertUnauthorized();
    }

    public function test_only_the_assigned_programmer_can_read_their_own_amount(): void
    {
        [$project, $customer, $admin, $a, $b] = $this->setupTeam();
        $id = $project->id;
        $manage = "/api/projects/$id/team-pay";
        $own = "/api/portal/projects/$id/my-pay";
        $this->actingAs($admin)->putJson("$manage/{$a->id}", ['revision' => 0, 'action' => 'agree', 'amount' => '2500.25'])->assertOk();
        $this->putJson("$manage/{$b->id}", ['revision' => 0, 'action' => 'agree', 'amount' => '6000.50'])->assertOk();

        foreach (['cliente', 'auditor', 'gestor'] as $role) {
            $account = User::factory()->create(['role' => $role, 'active' => true, 'customer_id' => $customer->id]);
            $this->actingAs($account)->getJson($own)->assertForbidden();
            $this->getJson($manage)->assertForbidden();
            $this->putJson("$manage/{$a->id}", [])->assertForbidden();
            if ($role === 'cliente') {
                $this->getJson("/api/portal/projects/$id")->assertOk()->assertDontSee('250025')->assertDontSee('600050');
            }
        }

        $response = $this->actingAs($a)->getJson($own.'?user_id='.$b->id)->assertOk()
            ->assertExactJson(['payment' => ['amount_cents' => 250025, 'paid_at' => null, 'released_cents' => 0,
                'available_cents' => 0, 'unreleased_cents' => 250025, 'awaiting_contract_price' => true]]);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->getJson($manage)->assertForbidden();
        $this->putJson("$manage/{$a->id}", [])->assertForbidden();
        $this->actingAs($b)->getJson($own)->assertExactJson(['payment' => ['amount_cents' => 600050, 'paid_at' => null, 'released_cents' => 0,
                'available_cents' => 0, 'unreleased_cents' => 600050, 'awaiting_contract_price' => true]]);
        $outsider = User::factory()->create(['role' => 'colaborador', 'active' => true]);
        $this->actingAs($outsider)->getJson($own)->assertNotFound();
        $this->actingAs($admin)->deleteJson("/api/projects/$id/team/{$a->id}")->assertOk();
        $this->actingAs($a)->getJson($own)->assertNotFound();
    }

    public function test_admin_validates_amount_and_records_an_external_payment_once(): void
    {
        [$project, , $admin, $a] = $this->setupTeam();
        $manage = "/api/projects/{$project->id}/team-pay/{$a->id}";
        $this->actingAs($admin)->putJson($manage, ['revision' => 0, 'action' => 'paid'])->assertUnprocessable();
        foreach (['0', '-25', '100.001'] as $invalid) {
            $this->putJson($manage, ['revision' => 0, 'action' => 'agree', 'amount' => $invalid])->assertUnprocessable();
        }
        $this->putJson($manage, ['revision' => 0, 'action' => 'agree', 'amount' => '2800.10'])->assertOk();
        $this->putJson($manage, ['revision' => 0, 'action' => 'paid'])->assertConflict();
        $this->putJson($manage, ['revision' => 1, 'action' => 'paid', 'amount' => '0.01'])->assertOk();
        $this->putJson($manage, ['revision' => 2, 'action' => 'agree', 'amount' => '1'])->assertConflict();
        $this->assertDatabaseHas('project_compensations', ['amount_cents' => 280010, 'revision' => 2, 'updated_by' => $admin->id]);
        $this->assertDatabaseCount('project_compensations', 1);
        $this->assertDatabaseCount('project_movements', 0);
        $data = $this->actingAs($a)->getJson("/api/portal/projects/{$project->id}/my-pay")->assertOk()
            ->assertJsonPath('payment.amount_cents', 280010)->json('payment');
        $this->assertNotNull($data['paid_at']);
    }

    private function setupTeam(): array
    {
        $customer = Customer::create(['name' => 'Empresa ejemplo', 'active' => true]);
        $project = Project::create(['name' => 'Proyecto ejemplo', 'customer_id' => $customer->id, 'status' => 'active']);
        $admin = User::factory()->create(['role' => 'administrador', 'active' => true]);
        $a = User::factory()->create(['role' => 'colaborador', 'active' => true]);
        $b = User::factory()->create(['role' => 'usuario', 'active' => true]);
        foreach ([$a, $b] as $worker) {
            $this->actingAs($admin)->postJson("/api/projects/{$project->id}/team", ['user_id' => $worker->id])->assertOk();
        }
        return [$project, $customer, $admin, $a, $b];
    }
}
