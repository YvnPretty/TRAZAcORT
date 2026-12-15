<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MilestoneReviewTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role, ?int $customer = null): User
    {
        return User::factory()->create(['role' => $role, 'active' => true, 'customer_id' => $customer]);
    }

    private function project(): Project
    {
        $owner = Customer::create(['name' => 'Taller', 'phone' => '5550100200', 'active' => true]);

        return Project::create(['name' => 'Inventario', 'customer_id' => $owner->id, 'status' => 'active']);
    }

    public function test_correction_approval_and_invalidation_keep_history_without_billing(): void
    {
        $project = $this->project();
        $root = "/api/projects/{$project->id}";
        $manager = $this->user('gestor');
        $member = $this->user('usuario');
        $this->actingAs($this->user('administrador'))->postJson("$root/team", ['user_id' => $member->id])->assertOk();
        $this->putJson("$root/rates/{$member->id}", ['rate' => '150.00', 'specialty' => 'Desarrollo', 'previous' => null])->assertOk();
        $team = "/api/portal/projects/{$project->id}";
        $stage = ['title' => 'Buscador', 'status' => 'active', 'planned_hours' => 8, 'actual_hours' => 12, 'hours_decision' => 'approved'];
        $id = $this->actingAs($member)->postJson("$team/milestones", $stage)->assertCreated()->json('id');
        $review = "$root/milestones/$id/review";
        $approve = ['decision' => 'approved', 'revision' => 0];
        $this->postJson($review, $approve)->assertForbidden();
        $request = ['decision' => 'returned', 'revision' => 0];
        $this->actingAs($manager)->postJson($review, $request)->assertJsonValidationErrors('reason');
        $this->postJson($review, $request + ['reason' => 'Descontar pruebas duplicadas'])->assertOk()->assertJsonPath('revision', 1);
        $this->postJson($review, $approve)->assertConflict();
        $this->actingAs($member)->getJson($team)->assertJsonPath('milestones.0.review_reason', 'Descontar pruebas duplicadas');
        $edit = "$team/milestones/$id";
        $this->patchJson($edit, ['revision' => 1, 'actual_hours' => 9] + $stage)->assertOk()->assertJsonPath('hours_decision', null);
        $this->actingAs($manager)->postJson($review, $approve)->assertConflict();
        $this->postJson($review, ['revision' => 2] + $approve)->assertOk()->assertJsonPath('reviewer', $manager->name);
        $this->postJson($review, ['revision' => 3] + $approve)->assertConflict();
        $this->getJson("$root/details")->assertJsonPath('milestones.0.hours_decision', 'approved')->assertJsonPath('totals.total_cost', 135000)->assertJsonPath('totals.invoiced', 0);
        $csv = $this->getJson("/api/audit/projects/{$project->id}/export/csv?action=hours.approved")->assertOk()->streamedContent();
        $this->assertStringContainsString('Horas aprobadas', $csv);
        $this->actingAs($member)->patchJson($edit, ['revision' => 2] + $stage)->assertConflict();
        $this->patchJson($edit, ['revision' => 3, 'actual_hours' => '9', 'status' => 'paused'] + $stage)->assertOk();
        $this->getJson($team)->assertJsonPath('milestones.0.hours_decision', 'approved');
        $this->patchJson($edit, ['revision' => 4] + $stage)->assertForbidden();
        $this->actingAs($manager)->patchJson("$root/milestones/$id", ['revision' => 4, 'workers' => [['id' => $member->id, 'hours' => 12]]] + $stage)->assertOk();
        $this->getJson("$root/details")->assertJsonPath('totals.total_cost', 0);
        $this->assertDatabaseHas('project_milestones', ['id' => $id, 'hours_decision' => null, 'reviewer' => null, 'actual_hours' => 12]);
        $this->assertDatabaseHas('project_events', ['action' => 'hours.reset', 'user_id' => $manager->id]);
        $this->actingAs($this->user('cliente', $project->customer_id))->getJson($team)->assertOk()
            ->assertJsonMissingPath('milestones.0.review_reason')->assertJsonMissingPath('milestones.0.revision')
            ->assertJsonMissingPath('milestones.0.reviewer')->assertJsonMissingPath('milestones.0.hours_decision');
    }

    public function test_review_requires_permission_correct_project_and_captured_hours(): void
    {
        $project = $this->project();
        $root = "/api/projects/{$project->id}/milestones";
        $decision = ['decision' => 'approved', 'revision' => 0];
        $this->postJson("$root/1/review", $decision)->assertUnauthorized();
        foreach (['auditor', 'cliente', 'colaborador'] as $role) {
            $this->actingAs($this->user($role))->postJson("$root/1/review", $decision)->assertForbidden();
        }
        $this->actingAs($this->user('administrador'));
        foreach ([['status' => 'active'], ['status' => 'cancelled', 'actual_hours' => 4]] as $row) {
            $id = $this->postJson($root, $row + ['title' => 'Entrega'])->assertCreated()->json('id');
            $this->postJson("$root/$id/review", $decision)->assertUnprocessable();
        }
        $id = $this->postJson($root, ['title' => 'Entrega', 'status' => 'active', 'actual_hours' => 0])->assertCreated()->json('id');
        $other = $this->project();
        $this->postJson("/api/projects/{$other->id}/milestones/$id/review", $decision)->assertNotFound();
        $this->postJson("$root/$id/review", ['decision' => 'otra'])->assertJsonValidationErrors(['decision', 'revision']);
        $this->postJson("$root/$id/review", $decision)->assertOk();
    }
}
