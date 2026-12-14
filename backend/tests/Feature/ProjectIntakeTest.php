<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProjectIntakeTest extends TestCase
{
    use RefreshDatabase;

    public function test_client_admin_manager_and_worker_share_only_their_own_workflow(): void
    {
        $customer = Customer::create(['name' => 'Café', 'phone' => '5550100200', 'active' => true]);
        $other = Customer::create(['name' => 'Ajeno', 'phone' => '5550100300', 'active' => true]);
        $client = $this->user('cliente', $customer->id);
        $outsider = $this->user('cliente', $other->id);
        $admin = $this->user('administrador');
        $manager = $this->user('gestor');
        $worker = $this->user('usuario');
        $foreign = Project::create(['name' => 'Ajeno', 'customer_id' => $other->id, 'status' => 'active']);

        $requests = '/api/project-requests';
        $intake = $this->actingAs($client)->postJson($requests, [
            'title' => 'Catálogo de Café', 'description' => 'Catálogo con pedidos y entrega.',
            'budget_cents' => 1500000, 'status' => 'accepted', 'quote_cents' => 1,
        ])->assertCreated()->json('id');
        $this->getJson($requests)->assertOk()->assertJsonPath('data.0.status', 'pending')
            ->assertJsonPath('data.0.quote_cents', null);
        $this->actingAs($outsider)->getJson($requests)->assertJsonCount(0, 'data');
        $this->getJson('/api/admin/project-requests')->assertForbidden();

        $quotePath = "/api/admin/project-requests/$intake/quote";
        $decision = "$requests/$intake/decision";
        $offer = ['scope' => 'Catálogo y carrito', 'quote_cents' => 1200000,
            'advance_cents' => 300000, 'payment_terms' => '25% al inicio, resto al entregar.'];
        $this->actingAs($manager)->postJson($quotePath, $offer)->assertForbidden();
        $this->actingAs($admin)->postJson($quotePath, ['advance_cents' => 1300000] + $offer)->assertUnprocessable();
        $this->postJson($quotePath, $offer)->assertOk();
        $accept = ['decision' => 'accept', 'quote_version' => 1];
        $this->actingAs($outsider)->postJson($decision, $accept)->assertNotFound();
        $this->actingAs($client)->postJson($decision, [
            'decision' => 'revise', 'quote_version' => 1, 'notes' => 'Incluir retiro en tienda.',
        ])->assertOk();
        $this->actingAs($admin)->postJson($quotePath, ['scope' => 'Catálogo y retiro'] + $offer)->assertOk();
        $this->actingAs($client)->postJson($decision, $accept)->assertConflict();
        $accept['quote_version'] = 2;
        $id = $this->postJson($decision, $accept)->assertOk()->json('project_id');
        $this->postJson($decision, $accept)->assertConflict();
        $this->assertDatabaseCount('projects', 2);
        $this->assertDatabaseEmpty('project_movements');
        $this->assertDatabaseHas('project_events', ['project_id' => $id, 'action' => 'quote.accepted']);
        $this->getJson("/api/portal/projects/$id")->assertOk()->assertJsonPath('agreement.quote_cents', 1200000);

        $project = "/api/projects/$id";
        $this->actingAs($manager)->getJson('/api/projects')->assertOk()->assertJsonCount(0);
        $this->putJson("$project/manager", ['manager_id' => $manager->id])->assertForbidden();
        $this->getJson("$project/details")->assertNotFound();
        $this->actingAs($admin)->putJson("$project/manager", ['manager_id' => $worker->id])->assertUnprocessable();
        $this->putJson("$project/manager", ['manager_id' => $manager->id])->assertOk();
        $this->actingAs($manager)->getJson('/api/projects')->assertOk()->assertJsonCount(1);
        $this->getJson('/api/project-overview')->assertOk()->assertJsonCount(1);
        $this->getJson('/api/audit/projects')->assertOk()->assertJsonCount(1);
        $this->getJson('/api/customers')->assertForbidden();
        $this->getJson("/api/projects/{$foreign->id}/details")->assertNotFound();
        $this->getJson("/api/audit/projects/{$foreign->id}/export/pdf")->assertNotFound();
        $this->postJson("/api/projects/{$foreign->id}/team", ['user_id' => $worker->id])->assertNotFound();
        $this->postJson("$project/team", ['user_id' => $worker->id])->assertOk();
        $this->actingAs($worker)->getJson("/api/portal/projects/$id")->assertOk()->assertJsonMissingPath('agreement');
        $this->getJson("$project/details")->assertForbidden();
        $this->actingAs($admin)->putJson("$project/manager", ['manager_id' => null])->assertOk();
        $this->actingAs($manager)->getJson("$project/details")->assertNotFound();
    }

    private function user(string $role, ?int $customer = null): User
    {
        return User::factory()->create(['role' => $role, 'customer_id' => $customer, 'active' => true]);
    }
}
