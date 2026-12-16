<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class TrialTeamTest extends TestCase
{
    use RefreshDatabase;

    public function test_legacy_confirmed_request_flows_to_a_scoped_project_without_finances(): void
    {
        $customer = Customer::create(['name' => 'Cliente de prueba', 'active' => true]);
        $client = $this->role('cliente', $customer->id);
        $otherClient = $this->role('cliente', $customer->id);
        $admin = $this->role('administrador');
        $manager = $this->role('gestor');
        $otherManager = $this->role('gestor');
        $member = $this->role('colaborador');
        $otherMember = $this->role('usuario');
        $this->actingAs($client);
        $draft = ['title' => 'Portal', 'brief' => 'Seguimiento', 'project_type' => 'portal',
            'payment_currency' => 'USD', 'links' => ['https://example.test/alcance']];
        $proof = $this->postJson('/api/requests/instant/preview', $draft)->assertOk()->json('proof');
        $id = $this->postJson('/api/requests/instant/accept', $draft + ['proof' => $proof])->assertCreated()->json('id');
        $route = "/api/requests/$id/trial-team";
        $setManager = ['revision' => 0, 'manager_id' => $manager->id];
        $this->actingAs($admin)->postJson("$route/manager", $setManager)->assertConflict();
        // Historical requests confirmed before checkout retirement retain team management.
        \Illuminate\Support\Facades\DB::table('project_requests')->where('id', $id)->update(['instant_payment' => 'simulated']);
        $this->actingAs($client);
        $this->postJson("$route/manager", $setManager)->assertForbidden();
        $this->actingAs($otherManager)->getJson('/api/requests')->assertJsonCount(0, 'requests');
        $this->actingAs($admin)->getJson('/api/requests')->assertJsonCount(2, 'managers');
        $this->postJson("$route/manager", ['manager_id' => $member->id] + $setManager)->assertUnprocessable();
        $this->postJson("$route/manager", $setManager)->assertOk();
        $this->postJson("$route/team", ['revision' => 1, 'team' => [$member->id]])->assertForbidden();
        $this->actingAs($otherManager)->postJson("$route/team", ['revision' => 1, 'team' => [$member->id]])->assertForbidden();
        $this->getJson("/api/requests/$id/references")->assertNotFound();
        $this->actingAs($manager)->postJson("$route/start", ['revision' => 1])->assertConflict();
        $this->postJson("$route/team", ['revision' => 1, 'team' => [$manager->id]])->assertUnprocessable();
        $this->postJson("$route/team", ['revision' => 1, 'team' => [$member->id]])->assertOk()->assertJsonPath('status', 'assigned');
        $this->postJson("$route/start", ['revision' => 1])->assertConflict();
        $project = $this->postJson("$route/start", ['revision' => 2])->assertOk()->json('project_id');
        $this->postJson("$route/start", ['revision' => 2])->assertConflict();
        $this->assertDatabaseCount('projects', 1);
        $this->assertDatabaseHas('projects', ['id' => $project, 'demo_manager_id' => $manager->id, 'price_cents' => null]);
        $this->assertDatabaseHas('project_references', ['project_id' => $project, 'request_id' => $id]);
        $this->assertDatabaseHas('project_events', ['project_id' => $project, 'action' => 'trial.started']);
        $this->postJson("/api/projects/$project/movements", ['kind' => 'payment'])->assertConflict();
        $this->getJson('/api/project-overview')->assertExactJson([]);
        $this->actingAs($otherManager)->getJson('/api/projects')->assertExactJson([]);
        $this->getJson("/api/projects/$project/details")->assertNotFound();
        $this->getJson("/api/audit/projects/$project")->assertNotFound();
        $this->getJson("/api/projects/$project/messages")->assertNotFound();
        $this->actingAs($otherClient)->getJson("/api/portal/projects/$project")->assertNotFound();
        $this->actingAs($otherMember)->getJson("/api/portal/projects/$project")->assertNotFound();
        $this->actingAs($member)->getJson("/api/portal/projects/$project")->assertOk()->assertJsonPath('project.is_demo', true);
        $this->actingAs($manager)->postJson("/api/projects/$project/milestones", [
            'title' => 'Diseño asignado', 'status' => 'active', 'assignee_id' => $member->id, 'due_on' => today()->addDays(5)->toDateString(),
        ])->assertCreated();
        $this->assertDatabaseHas('project_milestones', ['project_id' => $project, 'assignee_id' => $member->id, 'title' => 'Diseño asignado']);
        $this->actingAs($member)->postJson("/api/portal/projects/$project/milestones", [
            'title' => 'No reasignar', 'status' => 'active', 'assignee_id' => $member->id,
        ])->assertForbidden();
        $this->actingAs($client)->getJson('/api/requests')->assertJsonPath('requests.0.project_id', $project);
        $this->getJson("/api/portal/projects/$project")->assertOk()->assertJsonPath('project.is_demo', true)
            ->assertJsonPath('project.name', 'Portal · Prueba')->assertJsonPath('milestones.0.title', 'Planeación del proyecto')
            ->assertJsonPath('milestones.1.title', 'Diseño asignado')->assertJsonCount(0, 'movements');
        $this->actingAs($member)->getJson('/api/portal/projects')->assertOk()
            ->assertJsonPath('work.projects.0.is_demo', true)
            ->assertJsonPath('work.projects.0.payment', null)
            ->assertJsonPath('work.projects.0.tasks.0.title', 'Diseño asignado')
            ->assertJsonCount(1, 'work.projects.0.tasks');
        $this->assertDatabaseEmpty('project_movements');
    }

    private function role(string $role, ?int $customer = null): User
    {
        return User::factory()->create(['role' => $role, 'active' => true, 'customer_id' => $customer]);
    }
}
