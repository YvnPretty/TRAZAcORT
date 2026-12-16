<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\OfficialQuoteRate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class UnifiedQuotationTest extends TestCase
{
    use RefreshDatabase;

    public static function currencies(): array
    {
        return [['MXN', 1000000], ['USD', 19782447], ['EUR', 21232500]];
    }

    #[DataProvider('currencies')]
    public function test_accepted_quote_reaches_each_role_without_reentering_scope(string $currency, int $rate): void
    {
        $this->feed(today()->toDateString());
        $client = $this->user('cliente');
        $customer = \App\Models\Customer::create(['name' => 'Empresa QA', 'active' => true]);
        $client->update(['customer_id' => $customer->id]);
        $admin = $this->user('administrador');
        $manager = $this->user('gestor');
        $developer = $this->user('colaborador');
        $tester = $this->user('usuario');
        $body = ['title' => 'Portal nuevo', 'brief' => 'Catálogo sobre el diseño que adjuntamos',
            'payment_currency' => $currency, 'project_type' => 'portal',
            'features' => ['catalog'], 'desired_on' => today()->addMonth()->toDateString()];
        $root = '/api/requests';
        $preview = $this->actingAs($client)->postJson("$root/automatic/preview", $body)->assertOk()
            ->assertJsonPath('quote.rate_units', $rate)->assertJsonPath('quote.currency', $currency)
            ->assertJsonMissingPath('quote.work_catalog.0.rate')->json();
        $this->assertDatabaseCount('project_requests', 0);
        $accept = $body + ['proof' => $preview['proof']];
        $this->postJson("$root/instant/accept", $accept)->assertUnprocessable();
        $this->postJson("$root/automatic/confirm", ['title' => 'Otro'] + $accept)->assertUnprocessable();
        $id = $this->postJson("$root/automatic/confirm", $accept)->assertCreated()->json('id');
        $this->postJson("$root/automatic/confirm", $accept)->assertOk()->assertJsonPath('id', $id);
        $this->assertDatabaseCount('project_requests', 1);
        $this->assertDatabaseCount('project_movements', 0);
        $this->getJson($root)->assertJsonPath('requests.0.status', 'accepted')
            ->assertJsonPath('requests.0.instant_payment', null)
            ->assertJsonPath('requests.0.quotes.0.amount_cents', $preview['quote']['amount_cents'])
            ->assertJsonMissingPath('requests.0.quoted_work.0.rate');
        $this->actingAs($admin)->postJson("$root/$id/deliver-manager", ['revision' => 0, 'manager_id' => $manager->id])->assertOk();
        $plan = ['revision' => 1, 'workers' => [
            ['id' => $developer->id, 'areas' => ['análisis', 'frontend', 'backend', 'diseño'], 'rate' => 1],
            ['id' => $tester->id, 'areas' => ['pruebas'], 'rate' => 1],
        ], 'tasks' => [['title' => 'No reemplazar cotización', 'hours' => 5, 'area' => 'diseño']]];
        $this->actingAs($developer)->postJson("$root/$id/assign", $plan)->assertForbidden();
        $this->actingAs($manager)->getJson($root)->assertJsonCount(8, 'requests.0.quoted_work')
            ->assertJsonMissingPath('requests.0.quoted_work.0.rate');
        $this->postJson("$root/$id/assign", $plan)->assertOk();
        $pesos = 275000;
        $amount = \App\Support\PaymentCurrency::fromPesos($pesos, $rate);
        $this->actingAs($tester)->getJson('/api/portal/projects')->assertJsonPath('work.pending.0.payment.agreed_cents', $amount)
            ->assertJsonPath('work.pending.0.payment.currency', $currency)->assertJsonCount(2, 'work.pending.0.tasks')
            ->assertDontSee('No reemplazar cotización')->assertDontSee('Implementar la lógica');
        $project = $this->actingAs($manager)->postJson("$root/$id/start", ['revision' => 2])->assertOk()->json('project_id');
        $this->actingAs($tester)->getJson('/api/portal/projects')->assertJsonCount(0, 'work.pending')
            ->assertJsonPath('work.projects.0.payment.agreed_cents', $amount)
            ->assertJsonCount(2, 'work.projects.0.tasks');
        $this->actingAs($client)->getJson('/api/portal/projects')->assertJsonMissingPath('work');
        $this->actingAs($admin)->getJson("/api/projects/$project/team-pay")->assertNotFound();
        $this->getJson("/api/audit/projects/$project")->assertJsonMissingPath('events.1.after.quote.work_catalog');
        $this->assertDatabaseCount('project_movements', 0);
    }

    public function test_no_automatic_foreign_price_with_an_expired_reference(): void
    {
        $client = $this->user('cliente');
        $client->update(['customer_id' => \App\Models\Customer::create(['name' => 'Empresa QA', 'active' => true])->id]);
        $this->feed(today()->subDays(10)->toDateString());
        $this->actingAs($client)->postJson('/api/requests/automatic/preview', [
            'title' => 'Portal', 'brief' => 'Alcance', 'payment_currency' => 'USD', 'project_type' => 'portal',
        ])->assertStatus(503);
    }

    private function user(string $role): User
    {
        return User::factory()->create(['role' => $role, 'active' => true]);
    }

    private function feed(string $date): void
    {
        Http::fake([OfficialQuoteRate::URL => Http::response(
            "<gesmes:Envelope xmlns:gesmes='http://www.gesmes.org/xml/2002-08-01' xmlns='http://www.ecb.int/vocabulary/2002-08-01/eurofxref'><Cube><Cube time='$date'><Cube currency='USD' rate='1.0733'/><Cube currency='MXN' rate='21.2325'/></Cube></Cube></gesmes:Envelope>"
        )]);
    }
}
