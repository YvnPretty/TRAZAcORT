<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ProjectBudgetComparisonTest extends TestCase
{
    use RefreshDatabase;

    public function test_exports_selected_versions_and_current_budget_with_exact_deltas(): void
    {
        $project = $this->project();
        $manager = $this->user('gestor');
        $project->forceFill(['manager_id' => $manager->id])->save();
        $this->actingAs($manager);
        $root = "/api/projects/{$project->id}";
        $base = $this->postJson("$root/budget-versions", [
            'label' => '=Presupuesto aprobado', 'note' => "＠Revisión, \"México\"\nsegunda línea",
        ])->assertCreated()->json('id');
        $this->postJson("$root/movements", [
            'kind' => 'cost', 'concept' => 'Costo actual', 'currency' => 'MXN',
            'amount' => '10.01', 'occurred_on' => '2025-01-01',
        ])->assertCreated();
        $this->postJson("$root/movements", [
            'kind' => 'surcharge', 'concept' => 'Recargo', 'percent' => '15', 'occurred_on' => '2025-01-01',
        ])->assertCreated();
        $second = $this->postJson("$root/budget-versions", ['label' => 'Ámbito completo'])
            ->assertCreated()->json('id');
        $this->actingAs($this->user('administrador'));
        $csv = $this->getJson("$root/budget-versions/$base/comparison.csv?against=current")
            ->assertOk()->assertDownload("TrazaCost-presupuesto-{$project->id}-v1-actual.csv")
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->assertHeader('Cache-Control', 'no-store, private')->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        [$cost, $extra, $total] = $this->rows($csv);
        $this->assertSame("'=Proyecto Ñ", $cost['Proyecto']);
        $this->assertSame("'=Presupuesto aprobado", $cost['Nombre de la base']);
        $this->assertSame("'@César", $cost['Autor de la base']);
        $this->assertSame("'＠Revisión, \"México\"\nsegunda línea", $cost['Nota base']);
        $this->assertSame('Presupuesto actual', $cost['Nombre de comparación']);
        $this->assertSame(['10.01', '1.50', '11.51'], array_column([$cost, $extra, $total], 'Variación (MXN)'));
        $csv = $this->getJson("$root/budget-versions/$second/comparison.csv?against=$base")
            ->assertOk()->assertDownload("TrazaCost-presupuesto-{$project->id}-v2-v1.csv")->streamedContent();
        $rows = $this->rows($csv);
        $this->assertSame('Ámbito completo', $rows[0]['Nombre de la base']);
        $this->assertSame('1', $rows[0]['Versión comparada']);
        $this->assertSame(['-10.01', '-1.50', '-11.51'], array_column($rows, 'Variación (MXN)'));
    }

    public function test_export_rejects_other_projects_invalid_inputs_and_roles_without_finance_access(): void
    {
        $project = $this->project();
        $other = $this->project();
        $manager = $this->user('gestor');
        $project->forceFill(['manager_id' => $manager->id])->save();
        $this->actingAs($manager);
        $base = $this->postJson("/api/projects/$project->id/budget-versions", ['label' => 'Base'])->assertCreated()->json('id');
        $this->actingAs($this->user('administrador'));
        $elsewhere = $this->postJson("/api/projects/$other->id/budget-versions", ['label' => 'Otra'])->assertCreated()->json('id');
        $this->actingAs($manager);
        $export = "/api/projects/$project->id/budget-versions/$base/comparison.csv";
        $this->getJson("$export?against=$elsewhere")->assertNotFound();
        $this->getJson("/api/projects/$project->id/budget-versions/$elsewhere/comparison.csv?against=current")->assertNotFound();
        $this->getJson("$export?against=$base")->assertUnprocessable();
        $this->getJson("$export?against=otro")->assertUnprocessable();
        foreach (['cliente', 'colaborador', 'auditor'] as $role) {
            $this->actingAs($this->user($role, $project->customer_id));
            $this->getJson("$export?against=current")->assertForbidden();
        }
        auth()->logout();
        $this->getJson("$export?against=current")->assertUnauthorized();
    }

    private function rows(string $csv): array
    {
        $stream = fopen('php://memory', 'w+b');
        fwrite($stream, substr($csv, 3));
        rewind($stream);
        $headers = fgetcsv($stream, escape: '');
        $rows = [];
        while (($line = fgetcsv($stream, escape: '')) !== false) $rows[] = array_combine($headers, $line);
        fclose($stream);

        return $rows;
    }

    private function project(): Project
    {
        $customer = Customer::create(['name' => 'Cliente de prueba', 'phone' => '5550100200', 'active' => true]);

        return Project::create(['customer_id' => $customer->id, 'name' => '=Proyecto Ñ', 'status' => 'active']);
    }

    private function user(string $role, ?int $customer = null): User
    {
        return User::factory()->create(['role' => $role, 'customer_id' => $customer, 'active' => true, 'name' => '@César']);
    }
}
