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
        $this->postJson("/api/projects/$id/milestones", ['title' => 'Diseño', 'status' => 'active'])->assertCreated();
        $this->postJson("/api/projects/$id/movements", ['concept' => 'Anticipo', 'kind' => 'advance', 'amount' => '50',
            'currency' => 'MXN', 'occurred_on' => '2025-01-01'])->assertCreated();
        $this->actingAs($client)->getJson($portal)->assertOk()->assertJsonCount(1)->assertJsonPath('0.body', 'Entrega lista');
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
}
