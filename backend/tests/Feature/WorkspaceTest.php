<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_customers_require_login_and_inactive_accounts_cannot_enter(): void
    {
        $this->getJson('/api/customers')->assertUnauthorized();
        $this->getJson('/api/session')->assertOk()->assertJsonPath('user', null);
        $user = User::factory()->create(['role' => 'gestor', 'active' => false]);
        $this->postJson('/api/session', ['email' => $user->email, 'password' => 'password'])->assertUnprocessable();
    }

    public function test_staff_access_is_enforced_server_side(): void
    {
        $gestor = User::factory()->create(['role' => 'gestor', 'active' => true]);
        $this->actingAs($gestor)->getJson('/api/customers')->assertOk();
        $this->getJson('/api/users')->assertForbidden();
        $cliente = User::factory()->create(['role' => 'cliente', 'active' => true]);
        $this->actingAs($cliente)->getJson('/api/projects')->assertForbidden();
    }

    public function test_customer_and_project_can_be_edited_without_erasing_history(): void
    {
        $admin = User::factory()->create(['role' => 'administrador', 'active' => true]);
        $this->actingAs($admin);
        $id = $this->postJson('/api/customers', ['name' => 'Cliente de verificación', 'phone' => '55 5010 0200'])->assertCreated()->json('id');
        $this->patchJson("/api/customers/{$id}", ['phone' => '5550100200'])->assertOk();
        $pid = $this->postJson('/api/projects', [
            'name' => 'Proyecto de verificación', 'customer_id' => $id, 'status' => 'planning',
            'start_date' => '2026-11-01', 'delivery_date' => '2026-11-20',
        ])->assertCreated()->json('id');
        $this->patchJson("/api/projects/{$pid}", ['delivery_date' => '2026-10-31'])
            ->assertUnprocessable()->assertJsonValidationErrors('delivery_date');
        $this->patchJson("/api/projects/{$pid}", ['status' => 'active'])->assertOk();
        $this->patchJson("/api/customers/{$id}", ['active' => false])->assertOk();
        $this->postJson('/api/projects', ['name' => 'Otro', 'customer_id' => $id, 'status' => 'planning'])
            ->assertUnprocessable()->assertJsonValidationErrors('customer_id');
        $this->patchJson("/api/projects/{$pid}", ['customer_id' => (string) $id, 'status' => 'paused'])->assertOk();
        $this->deleteJson("/api/customers/{$id}")->assertStatus(405);
        $this->assertDatabaseHas('projects', ['id' => $pid, 'customer_id' => $id, 'status' => 'paused']);
        $this->assertDatabaseHas('customers', ['id' => $id, 'active' => false]);
    }

    public function test_phone_is_required_and_cannot_be_erased(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'gestor', 'active' => true]));
        foreach ([[], ['phone' => null], ['phone' => '  '], ['phone' => '123'], ['phone' => '123456789a'], ['phone' => '+1234567890123456']] as $input) {
            $this->postJson('/api/customers', ['name' => 'Demo'] + $input)
                ->assertUnprocessable()->assertJsonValidationErrors('phone');
        }
        $this->assertDatabaseCount('customers', 0);
        $id = $this->postJson('/api/customers', ['name' => 'Demo', 'phone' => '+1 202-555-0142'])->assertCreated()->json('id');
        $this->patchJson("/api/customers/{$id}", ['phone' => ''])->assertUnprocessable()->assertJsonValidationErrors('phone');
        $this->assertDatabaseHas('customers', ['id' => $id, 'phone' => '+1 202-555-0142']);
    }

    public function test_active_user_can_sign_in_and_out(): void
    {
        $user = User::factory()->create(['role' => 'gestor', 'active' => true]);
        $this->postJson('/api/session', ['email' => $user->email, 'password' => 'password'])
            ->assertOk()->assertJsonPath('user.id', $user->id)
            ->assertJsonMissingPath('user.password');
        $this->deleteJson('/api/session')->assertOk()->assertJsonPath('user', null);
        $this->assertGuest();
    }

    public function test_collaborator_registration_starts_without_projects(): void
    {
        $response = $this->postJson('/api/register', [
            'name' => 'Nuevo colaborador',
            'email' => 'nuevo@example.test',
            'password' => 'strong-password',
            'password_confirmation' => 'strong-password',
            'role' => 'colaborador',
        ]);

        $response->assertCreated()->assertJsonPath('user.role', 'colaborador')
            ->assertJsonMissingPath('user.password');
        $this->assertDatabaseHas('users', [
            'email' => 'nuevo@example.test',
            'role' => 'colaborador',
            'active' => true,
        ]);
        $this->assertAuthenticated();
        $this->assertDatabaseCount('customers', 0);
        $this->getJson('/api/portal/projects')->assertOk()->assertJsonCount(0, 'projects');
        $this->assertNotSame('strong-password', User::where('email', 'nuevo@example.test')->value('password'));
        $this->getJson('/api/users')->assertForbidden();
    }

    public function test_client_registration_creates_a_separate_customer_even_with_a_matching_email(): void
    {
        $email = 'cliente@example.test';
        $existing = Customer::create(['name' => 'Otra ficha', 'email' => $email, 'active' => true]);
        $this->postJson('/api/register', [
            'name' => 'Ana', 'email' => $email, 'role' => 'cliente',
            'password' => 'strong-password', 'password_confirmation' => 'strong-password',
        ])->assertCreated()->assertJsonPath('user.role', 'cliente');

        $user = User::where('email', $email)->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertNotSame($existing->id, $user->customer_id);
        $this->assertDatabaseHas('customers', ['id' => $user->customer_id, 'email' => $email, 'name' => 'Ana']);
        $this->getJson('/api/portal/projects')->assertOk()->assertJsonCount(0, 'projects');
        $this->getJson('/api/users')->assertForbidden();
    }

    public function test_registration_rejects_other_roles_and_external_customer_links(): void
    {
        $data = ['name' => 'Ana', 'email' => 'ana@example.test', 'password' => 'strong-password',
            'password_confirmation' => 'strong-password'];
        foreach (['administrador', 'usuario', null] as $role) {
            $this->postJson('/api/register', $data + ['role' => $role])->assertUnprocessable()->assertJsonValidationErrors('role');
        }
        $this->postJson('/api/register', $data + ['role' => 'cliente', 'customer_id' => 1])
            ->assertUnprocessable()->assertJsonValidationErrors('customer_id');
        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('customers', 0);
    }

    public function test_public_registration_validates_password_and_unique_email(): void
    {
        User::factory()->create(['email' => 'existing@example.test']);

        $this->postJson('/api/register', [
            'name' => 'Nuevo usuario', 'role' => 'cliente',
            'email' => 'existing@example.test',
            'password' => 'short',
            'password_confirmation' => 'different',
        ])->assertUnprocessable()->assertJsonValidationErrors(['email', 'password']);

        $this->assertDatabaseCount('users', 1);
    }
}
