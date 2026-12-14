<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class AuditFiltersTest extends TestCase
{
    use RefreshDatabase;

    public function test_combined_filters_restrict_every_format_but_keep_the_project_balance(): void
    {
        $customer = Customer::create(['name' => 'Café Nube', 'phone' => '5550100200', 'active' => true]);
        $project = Project::create(['customer_id' => $customer->id, 'name' => 'Nube', 'status' => 'active']);
        $other = Project::create(['customer_id' => $customer->id, 'name' => 'Otro', 'status' => 'active']);
        $manager = User::factory()->create(['role' => 'gestor', 'active' => true]);
        $project->forceFill(['manager_id' => $manager->id])->save();
        $this->actingAs($manager);
        $this->postJson("/api/projects/{$project->id}/movements", [
            'kind' => 'invoice', 'concept' => 'Saldo del proyecto', 'currency' => 'MXN',
            'amount' => '500', 'occurred_on' => '2025-01-01',
        ])->assertCreated();
        DB::table('project_events')->where('project_id', $project->id)->update(['created_at' => '2025-12-12 23:59:59']);
        $this->event($project, '2025-12-13 00:00:00', 'César López', 'milestone.created', 'Inicio dentro');
        $this->event($project, '2025-12-15 23:59:59', 'César López', 'milestone.created', 'Cierre dentro');
        $this->event($project, '2025-12-16 00:00:00', 'César López', 'milestone.created', 'Día posterior');
        $this->event($project, '2025-12-14 15:03:12', 'Ana', 'milestone.created', 'Otro responsable');
        $this->event($project, '2025-12-14 15:03:12', 'César López', 'milestone.updated', 'Otra acción');
        $this->event($other, '2025-12-14 15:03:12', 'César López', 'milestone.created', 'Otro proyecto');
        $this->event($other, '2025-12-14 15:03:12', 'Persona ajena', 'project.created', 'Nombre ajeno');

        $actor = 'César López';
        $params = ['from' => '2025-12-13', 'to' => '2025-12-15', 'actor' => $actor, 'action' => 'milestone.created'];
        $query = http_build_query($params);
        $endpoint = "/api/audit/projects/{$project->id}";
        $this->actingAs(User::factory()->create(['role' => 'auditor', 'active' => true]));
        $this->getJson("$endpoint?$query&include_options=1")->assertOk()->assertJsonCount(2, 'events')
            ->assertJsonPath('events.0.after.title', 'Cierre dentro')->assertJsonPath('events.1.after.title', 'Inicio dentro')
            ->assertJsonPath('filters', $params)->assertJsonPath('current_project_balance_mxn_cents', 50000)
            ->assertJsonPath('filter_options.actions.0.label', 'Etapa creada')
            ->assertJsonMissing(['Persona ajena']);
        $this->getJson($endpoint)->assertOk()->assertJsonCount(6, 'events')
            ->assertJsonMissingPath('filters')->assertJsonMissingPath('filter_options');
        $this->getJson("$endpoint?to=2025-12-12")->assertOk()->assertJsonCount(1, 'events');

        $csv = $this->getJson("$endpoint/export/csv?$query")->assertOk()->streamedContent();
        foreach (['Cierre dentro', 'Inicio dentro', '2025-12-13', $actor, 'Saldo actual del proyecto MXN', '500.00'] as $value) {
            $this->assertStringContainsString($value, $csv);
        }
        foreach (['Otro responsable', 'Otra acción', 'Otro proyecto', 'Día posterior', 'Saldo del proyecto'] as $value) {
            $this->assertStringNotContainsString($value, $csv);
        }
        $pdf = $this->getJson("$endpoint/export/pdf?$query")->assertOk()->getContent();
        foreach (['Cierre dentro', 'Inicio dentro', 'Eventos filtrados', 'Saldo 500.00', '2025-12-13'] as $value) {
            $this->assertStringContainsString($value, $pdf);
        }
        foreach (['Otro responsable', 'Otro proyecto', 'Saldo del proyecto'] as $value) {
            $this->assertStringNotContainsString($value, $pdf);
        }

        $this->getJson("$endpoint?from=2025-12-15&to=2025-12-13")->assertUnprocessable()->assertJsonValidationErrors('to');
        $this->getJson("$endpoint/export/csv?from=2025-02-31")->assertUnprocessable()->assertJsonValidationErrors('from');
        $this->getJson("$endpoint/export/pdf?action[]=milestone.created")->assertUnprocessable()->assertJsonValidationErrors('action');
        $this->getJson("$endpoint?actor=SinCoincidencia")->assertOk()->assertJsonCount(0, 'events');

        $this->actingAs(User::factory()->create(['role' => 'cliente', 'active' => true, 'customer_id' => $customer->id]));
        $this->getJson("$endpoint?$query")->assertForbidden();
        $this->getJson("$endpoint/export/pdf?$query")->assertForbidden();
    }

    private function event(Project $project, string $date, string $actor, string $action, string $title): void
    {
        DB::table('project_events')->insert(['project_id' => $project->id, 'actor' => $actor,
            'action' => $action, 'created_at' => $date, 'after' => json_encode(['title' => $title])]);
    }
}
