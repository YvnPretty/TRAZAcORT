<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProjectEconomicsTest extends TestCase
{
    use RefreshDatabase;

    private function setupProject(): array
    {
        $customer = Customer::create(['name' => 'Taller', 'active' => true]);
        $project = Project::create(['name' => 'Portal', 'customer_id' => $customer->id, 'status' => 'active']);
        $admin = User::factory()->create(['role' => 'administrador', 'active' => true]);
        $root = "/api/projects/{$project->id}";
        $this->actingAs($admin);
        $people = User::factory()->count(2)->create(['role' => 'colaborador', 'active' => true]);
        foreach ($people as $person) {
            $this->postJson("$root/team", ['user_id' => $person->id])->assertOk();
        }

        return [$root, $people[0], $people[1], $admin, $project];
    }

    public function test_approval_posts_frozen_rates_once_and_correction_reverses_only_labor(): void
    {
        [$url,$one,$two,$admin,$project] = $this->setupProject();
        foreach ([[$one, '200.15'], [$two, '125.20']] as [$member,$rate]) {
            $this->putJson("$url/rates/{$member->id}", ['rate' => $rate, 'specialty' => 'QA', 'previous' => null])->assertOk();
        }
        $this->putJson("$url/plan", ['price' => '1500', 'budget' => '900', 'revision' => 0])->assertOk();
        $this->putJson("$url/plan", ['price' => '100', 'budget' => '0', 'revision' => 0])->assertConflict();
        $stage = ['work_note' => 'Pruebas de carga', 'worked_on' => today()->toDateString(), 'title' => 'Pruebas', 'status' => 'active', 'actual_hours' => 5, 'workers' => [
            ['id' => $one->id, 'hours' => 3], ['id' => $two->id, 'hours' => 2],
        ]];
        $id = $this->postJson("$url/milestones", $stage)->assertCreated()->json('id');
        $this->putJson("$url/rates/{$one->id}", ['rate' => '350', 'specialty' => 'QA', 'previous' => 20015])->assertOk();
        $this->getJson("$url/details")->assertJsonPath('economics.labor', 0)
            ->assertJsonCount(2, 'ledger.rows')->assertJsonPath('ledger.history.1.note', 'Pruebas de carga');
        $review = "$url/milestones/$id/review";
        $this->postJson($review, ['decision' => 'approved', 'revision' => 0])->assertOk();
        $this->postJson($review, ['decision' => 'approved', 'revision' => 0])->assertConflict();
        $this->assertDatabaseCount('project_movements', 2);
        $this->postJson("$url/movements", ['kind' => 'cost', 'concept' => 'Licencia', 'technology' => 'GitHub', 'amount' => '5', 'currency' => 'USD', 'exchange_rate' => '20', 'occurred_on' => '2025-01-01'])->assertCreated();
        $result = $this->getJson("$url/details")->assertJsonPath('economics.labor', 85085)
            ->assertJsonPath('economics.technologies.0.cents', 10000)->assertJsonPath('economics.profit', 54915)
            ->assertJsonPath('economics.margin', 36.61)->assertJsonPath('economics.remaining', -5085)
            ->assertJsonPath('totals.invoiced', 0)->assertJsonPath('totals.total_cost', 95085);
        $this->getJson('/api/project-overview')->assertJsonPath('0.over_budget', true);
        $movement = $result->json('movements.0.id');
        $this->postJson("$url/movements/$movement/void", ['reason' => 'prueba'])->assertUnprocessable();
        $version = $this->postJson("$url/budget-versions", ['label' => 'Corte'])->assertCreated()->json('id');
        $this->patchJson("$url/milestones/$id", ['revision' => 1, 'status' => 'cancelled'] + $stage)->assertOk();
        $this->getJson("$url/details")->assertJsonPath('totals.total_cost', 10000);
        $this->getJson("$url/budget-versions/$version")->assertJsonPath('totals.total_cost', 95085);
        $this->assertDatabaseCount('project_movements', 3);
        $this->assertDatabaseHas('project_events', ['action' => 'movement.voided']);
        $this->actingAs($one)->getJson("/api/portal/projects/{$project->id}")->assertOk()
            ->assertJsonMissingPath('milestones.0.labor.0.hourly_cents')->assertJsonMissingPath('project.price_cents')
            ->assertJsonMissingPath('economics')
            ->assertJsonMissing(['worker' => $two->id])->assertJsonPath('ledger.rate', 35000);
    }

    public function test_invalid_splits_and_missing_rates_do_not_generate_partial_costs(): void
    {
        [$url,$one,$two,$admin,$project] = $this->setupProject();
        $this->putJson("$url/rates/{$one->id}", ['rate' => '120', 'specialty' => 'Diseño', 'previous' => null])->assertOk();
        $row = ['title' => 'Interfaz', 'actual_hours' => 2, 'status' => 'active'];
        $line = ['id' => $one->id, 'hours' => 1];
        $this->postJson("$url/milestones", $row + ['workers' => [$line]])->assertUnprocessable();
        $this->postJson("$url/milestones", $row + ['workers' => [$line, $line]])->assertUnprocessable();
        $this->postJson("$url/milestones", $row + ['workers' => [['id' => $admin->id, 'hours' => 2]]])->assertUnprocessable();
        $id = $this->postJson("$url/milestones", $row + ['workers' => [$line, ['id' => $two->id, 'hours' => 1]]])->assertCreated()->json('id');
        $this->postJson("$url/milestones/$id/review", ['revision' => 0, 'decision' => 'approved'])->assertUnprocessable();
        $this->assertDatabaseCount('project_movements', 0);
        $this->assertDatabaseHas('project_milestones', ['id' => $id, 'hours_decision' => null]);
        $this->putJson("$url/plan", ['price' => 0, 'budget' => 0, 'revision' => 0])->assertOk();
        $this->getJson("$url/details")->assertJsonPath('economics.margin', null);
        $this->actingAs($one)->putJson("$url/plan", [])->assertForbidden();
        $this->putJson("$url/rates/{$one->id}", [])->assertForbidden();
        $this->patchJson("/api/portal/projects/{$project->id}/milestones/$id", $row + ['workers' => [['id' => $one->id, 'hours' => 2]]])->assertForbidden();
    }
}
