<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProjectMessagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_project_overview_reports_overdue_and_next_delivery(): void
    {
        $customer = Customer::create(['name' => 'Operación', 'phone' => '5550100200', 'active' => true]);
        $project = Project::create([
            'name' => 'Proyecto vencido',
            'customer_id' => $customer->id,
            'status' => 'active',
            'start_date' => '2026-01-01',
            'delivery_date' => '2026-01-31',
        ]);
        $gestor = User::factory()->create(['role' => 'gestor', 'active' => true]);
        $this->actingAs($gestor);

        $this->postJson("/api/projects/{$project->id}/milestones", [
            'title' => 'Entrega próxima',
            'status' => 'planning',
            'due_on' => '2099-01-15',
        ])->assertCreated();

        $this->getJson('/api/project-overview')
            ->assertOk()
            ->assertJsonPath('0.overdue', true)
            ->assertJsonPath('0.next_delivery.title', 'Entrega próxima')
            ->assertJsonPath('0.next_delivery.due_on', '2099-01-15');
    }

    public function test_calendar_returns_project_and_milestone_dates_with_filters(): void
    {
        $customer = Customer::create(['name' => 'Calendario', 'phone' => '5550100200', 'active' => true]);
        $project = Project::create([
            'name' => 'Proyecto calendario',
            'customer_id' => $customer->id,
            'responsible' => 'Ana',
            'status' => 'active',
            'delivery_date' => '2026-12-20',
        ]);
        $gestor = User::factory()->create(['role' => 'gestor', 'active' => true]);
        $this->actingAs($gestor);
        $this->postJson("/api/projects/{$project->id}/milestones", [
            'title' => 'Diseño mensual',
            'status' => 'planning',
            'due_on' => '2026-12-14',
        ])->assertCreated();

        $this->getJson('/api/calendar')
            ->assertOk()
            ->assertJsonPath('responsibles.0', 'Ana')
            ->assertJsonFragment(['title' => 'Proyecto calendario', 'date' => '2026-12-20', 'responsible' => 'Ana'])
            ->assertJsonFragment(['title' => 'Diseño mensual', 'date' => '2026-12-14', 'responsible' => 'Ana']);
    }

    public function test_messages_are_scoped_to_project_and_visibility(): void
    {
        $one = Customer::create(['name' => 'Primero', 'phone' => '5550100200', 'active' => true]);
        $two = Customer::create(['name' => 'Segundo', 'phone' => '5550100201', 'active' => true]);
        $project = Project::create(['name' => 'Demo', 'customer_id' => $one->id, 'status' => 'active']);
        $team = User::factory()->create(['role' => 'gestor', 'active' => true]);
        $client = User::factory()->create(['role' => 'cliente', 'active' => true, 'customer_id' => $one->id]);
        $other = User::factory()->create(['role' => 'cliente', 'active' => true, 'customer_id' => $two->id]);
        $id = $project->id;
        $staff = "/api/projects/$id/messages";
        $portal = "/api/portal/projects/$id/messages";
        $this->actingAs($team)->postJson($staff, ['body' => 'Nota privada', 'visibility' => 'internal'])->assertCreated();
        $this->postJson($staff, ['body' => 'Entrega lista', 'visibility' => 'shared'])->assertCreated();
        $this->getJson($staff.'?channel=internal')->assertOk()->assertJsonCount(1)->assertJsonPath('0.body', 'Nota privada');
        $this->getJson($staff.'?channel=shared')->assertOk()->assertJsonCount(1)->assertJsonPath('0.body', 'Entrega lista');
        $this->getJson($staff.'?channel=other')->assertUnprocessable();
        $this->postJson("/api/projects/$id/milestones", ['title' => 'Diseño', 'status' => 'active'])->assertCreated();
        $this->postJson("/api/projects/$id/movements", ['concept' => 'Anticipo', 'kind' => 'advance', 'amount' => '50',
            'currency' => 'MXN', 'occurred_on' => '2025-01-01'])->assertCreated();
        $this->actingAs($client)->getJson($portal)->assertOk()->assertJsonCount(1)->assertJsonPath('0.body', 'Entrega lista');
        $this->getJson($portal.'?channel=internal')->assertOk()->assertJsonCount(0);
        $this->postJson($portal, ['body' => 'Gracias', 'visibility' => 'internal', 'author' => 'Inventado'])
            ->assertCreated()->assertJsonPath('visibility', 'shared')->assertJsonPath('author', $client->name)
            ->assertJsonMissingPath('user_id');
        $this->getJson('/api/project-overview')->assertForbidden();
        $this->getJson($staff)->assertForbidden();
        $this->actingAs($other)->getJson($portal)->assertNotFound();
        $this->postJson($portal, ['body' => 'No autorizado'])->assertNotFound();
        $this->actingAs($team)->getJson($staff)->assertOk()->assertJsonCount(3)->assertJsonPath('2.body', 'Nota privada');
        $this->getJson('/api/project-overview')->assertOk()->assertJsonPath('0.stages', 1)
            ->assertJsonPath('0.completed', 0)->assertJsonPath('0.collected', 5000)
            ->assertJsonPath('0.latest.author', $client->name)->assertJsonMissingPath('0.latest.body');
        $this->getJson("/api/audit/projects/$id")->assertOk()->assertJsonPath('events.0.action', 'message.created')
            ->assertJsonMissingPath('events.0.after.body');
    }

    public function test_usuario_can_use_group_chat_only_in_assigned_projects(): void
    {
        $customer = Customer::create(['name' => 'Equipo', 'phone' => '5550100200', 'active' => true]);
        $project = Project::create(['name' => 'Proyecto asignado', 'customer_id' => $customer->id, 'status' => 'active']);
        $other = Project::create(['name' => 'Proyecto ajeno', 'customer_id' => $customer->id, 'status' => 'active']);
        $admin = User::factory()->create(['role' => 'administrador', 'active' => true]);
        $gestor = User::factory()->create(['role' => 'gestor', 'active' => true]);
        $user = User::factory()->create(['role' => 'usuario', 'active' => true]);
        $teamPath = "/api/projects/{$project->id}/team";
        $chatPath = "/api/portal/projects/{$project->id}/messages";

        $this->actingAs($admin)->postJson($teamPath, ['user_id' => $user->id])->assertOk();
        $this->actingAs($gestor)->postJson("/api/projects/{$project->id}/messages", [
            'body' => 'Nota interna', 'visibility' => 'internal',
        ])->assertCreated();
        $this->actingAs($user)->getJson($chatPath)->assertOk()->assertJsonCount(1)
            ->assertJsonPath('0.body', 'Nota interna');
        $this->postJson($chatPath, ['body' => 'Actualización del usuario', 'visibility' => 'internal'])
            ->assertCreated()->assertJsonPath('author_role', 'usuario')->assertJsonPath('visibility', 'internal');
        $this->getJson("/api/portal/projects/{$other->id}/messages")->assertNotFound();
        $this->postJson("/api/portal/projects/{$other->id}/messages", ['body' => 'No autorizado'])->assertNotFound();
        $this->getJson("/api/projects/{$project->id}/messages")->assertForbidden();
    }
}
