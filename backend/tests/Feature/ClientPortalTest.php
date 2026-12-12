<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClientPortalTest extends TestCase
{
    use RefreshDatabase;

    public function test_client_gets_only_safe_fields_from_own_projects(): void
    {
        $own = $this->customer('Empresa propia');
        $other = $this->customer('Otra empresa');
        $project = Project::create(['customer_id' => $own->id, 'name' => 'Proyecto propio', 'status' => 'active', 'responsible' => 'Interno']);
        $foreign = Project::create(['customer_id' => $other->id, 'name' => 'Proyecto ajeno', 'status' => 'active']);
        $this->getJson('/api/portal/projects')->assertUnauthorized();

        $this->actingAs($this->account($own->id));
        $this->getJson('/api/portal/projects?customer_id='.$other->id)->assertOk()
            ->assertJsonCount(1, 'projects')->assertJsonPath('projects.0.id', $project->id)
            ->assertJsonMissingPath('projects.0.responsible')->assertJsonMissingPath('projects.0.customer_id');
        $this->getJson('/api/customers')->assertForbidden();
        $this->getJson('/api/projects/'.$foreign->id)->assertForbidden();
        $this->patchJson('/api/projects/'.$project->id, ['name' => 'Cambio'])->assertForbidden();
        $this->getJson('/api/users')->assertForbidden();

        $own->update(['active' => false]);
        $this->getJson('/api/portal/projects')->assertOk()->assertJsonPath('projects', []);
    }

    public function test_admin_can_link_client_and_unlinked_accounts_see_nothing(): void
    {
        $own = $this->customer('Empresa propia');
        $this->actingAs(User::factory()->create(['role' => 'administrador', 'active' => true]));
        $this->getJson('/api/portal/projects')->assertForbidden();
        $this->postJson('/api/users', [
            'name' => 'Cliente', 'email' => 'cliente@example.test', 'password' => 'password',
            'role' => 'cliente', 'customer_id' => $own->id,
        ])->assertCreated()->assertJsonPath('customer_id', $own->id);
        $this->actingAs($this->account(null))->getJson('/api/portal/projects')
            ->assertOk()->assertJsonPath('projects', []);
    }

    private function customer(string $name): Customer
    {
        return Customer::create(['name' => $name, 'phone' => '5550100200', 'active' => true]);
    }

    private function account(?int $id): User
    {
        return User::factory()->create(['role' => 'cliente', 'active' => true, 'customer_id' => $id]);
    }
}
