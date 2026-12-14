<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class AuditExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_audit_csv_and_pdf_preserve_currency_balance_and_role_boundaries(): void
    {
        $customer = Customer::create(['name' => 'Café Ñube', 'phone' => '5550100200', 'active' => true]);
        $project = Project::create(['customer_id' => $customer->id, 'name' => '=Café Ñube', 'status' => 'active']);
        $other = Project::create(['customer_id' => $customer->id, 'name' => 'Otro', 'status' => 'active']);
        $manager = User::factory()->create(['role' => 'gestor', 'active' => true, 'name' => '@César López']);
        $project->forceFill(['manager_id' => $manager->id])->save();
        $this->actingAs($manager);
        $date = '2025-01-01';
        $this->postJson("/api/projects/{$project->id}/movements", [
            'kind' => 'invoice', 'concept' => "Facturación (diseño) \\ final",
            'currency' => 'USD', 'amount' => '100.25', 'exchange_rate' => '19.125000', 'occurred_on' => $date,
        ])->assertCreated();
        $this->actingAs(User::factory()->create(['role' => 'administrador', 'active' => true]));
        $this->postJson("/api/projects/{$other->id}/movements", [
            'kind' => 'invoice', 'concept' => 'NO_REVELAR_OTRO_PROYECTO',
            'currency' => 'MXN', 'amount' => '20', 'occurred_on' => $date,
        ])->assertCreated();
        // Un campo fuera de la forma visible de auditoría no debe proyectarse.
        $event = DB::table('project_events')->where('project_id', $project->id)->first();
        $payload = json_decode($event->after, true, flags: JSON_THROW_ON_ERROR);
        DB::table('project_events')->where('id', $event->id)->update([
            'after' => json_encode($payload + ['private_sentinel' => 'NO_REVELAR_CAMPO']),
        ]);

        $endpoint = "/api/audit/projects/{$project->id}";
        $this->actingAs(User::factory()->create(['role' => 'auditor', 'active' => true]));
        $csv = $this->getJson("$endpoint/export/csv")->assertOk()->assertDownload("TrazaCost-auditoria-{$project->id}.csv")
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $stream = fopen('php://memory', 'w+b');
        fwrite($stream, substr($csv, 3));
        rewind($stream);
        $headers = fgetcsv($stream, escape: '');
        $row = array_combine($headers, fgetcsv($stream, escape: ''));
        fclose($stream);
        $this->assertSame("'=Café Ñube", $row['Proyecto']);
        $this->assertSame("'@César López", $row['Responsable']);
        $this->assertSame('USD', $row['Moneda']);
        $this->assertSame('100.25', $row['Importe original']);
        $this->assertSame('19.125000', $row['Tipo de cambio a MXN']);
        $this->assertSame('1917.28', $row['Importe MXN']);
        $this->assertSame('1917.28', $row['Saldo actual MXN']);
        $this->assertStringNotContainsString('NO_REVELAR', $csv);

        $pdf = $this->getJson("$endpoint/export/pdf")->assertOk()->assertDownload("TrazaCost-auditoria-{$project->id}.pdf")
            ->assertHeader('Content-Type', 'application/pdf')->getContent();
        $this->assertStringStartsWith('%PDF-1.4', $pdf);
        $this->assertStringContainsString('USD 100.25', $pdf);
        $this->assertStringContainsString('19.125000', $pdf);
        $this->assertStringContainsString('Saldo 1917.28', $pdf);
        $this->assertStringNotContainsString('NO_REVELAR', $pdf);
        $this->getJson($endpoint)->assertOk()->assertJsonPath('events.0.after.currency', 'USD');

        foreach (['cliente', 'colaborador'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role, 'active' => true, 'customer_id' => $customer->id]));
            $this->getJson("$endpoint/export/csv")->assertForbidden();
            $this->getJson("$endpoint/export/pdf")->assertForbidden();
        }
        auth()->logout();
        $this->getJson("$endpoint/export/pdf")->assertUnauthorized();
    }
}
