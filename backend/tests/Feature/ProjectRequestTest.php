<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProjectRequestTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        return User::factory()->create(['role' => $role, 'active' => true]);
    }

    public static function currencies(): array
    {
        return [
            'pesos' => ['MXN', '1', 1800005, 1550000, 1550000],
            'dólares' => ['USD', '18.05', 99723, 85873, 1550008],
            'euros' => ['EUR', '20.5', 87805, 75610, 1550005],
        ];
    }

    #[DataProvider('currencies')]
    public function test_request_to_project_requires_published_accepted_version_and_active_team(string $currency, string $rate, int $firstCents, int $acceptedCents, int $acceptedPesos): void
    {
        $this->getJson('/api/requests')->assertUnauthorized();
        $this->postJson('/api/requests', ['payment_currency' => 'USD'])->assertUnauthorized();
        $this->postJson('/api/register', ['role' => 'cliente', 'name' => 'Mariana', 'email' => 'mariana@example.test', 'password' => 'testing123', 'password_confirmation' => 'testing123'])->assertCreated();
        $client = auth()->user();
        $manager = $this->user('gestor');
        $admin = $this->user('administrador');
        $author = $this->user('colaborador');
        $dev = $this->user('usuario');
        $stranger = $this->user('gestor');
        $partner = $this->user('colaborador');
        $other = $this->user('cliente');
        $other->update(['customer_id' => $client->customer_id]);
        $brief = ['title' => 'Portal', 'brief' => 'Ventas', 'customer_id' => 999];
        $this->postJson('/api/requests', $brief)->assertJsonValidationErrors('payment_currency');
        $this->postJson('/api/requests', $brief + ['payment_currency' => 'GBP'])->assertJsonValidationErrors('payment_currency');
        $id = $this->postJson('/api/requests', $brief + ['payment_currency' => $currency])->assertCreated()->json('id');
        $this->getJson('/api/requests')->assertJsonPath('requests.0.payment_currency', $currency);
        $url = "/api/requests/$id";
        $this->actingAs($other)->getJson('/api/requests')->assertJsonCount(0, 'requests');
        $this->actingAs($this->user('auditor'))->getJson('/api/requests')->assertForbidden();
        $this->actingAs($manager)->postJson('/api/requests')->assertForbidden();
        $this->postJson("$url/start", ['revision' => 0])->assertForbidden();
        $this->postJson("$url/review", ['revision' => 0, 'estimator_id' => $author->id])->assertOk();
        $data = ['scope' => 'Catálogo con envíos', 'delivery_on' => today()->addMonth()->toDateString(), 'base_amount_mxn' => '18000.05'];
        $this->actingAs($dev)->getJson('/api/requests')->assertJsonCount(0, 'requests');
        $this->postJson("$url/quote", ['revision' => 1] + $data)->assertForbidden();
        $this->actingAs($author)->postJson("$url/quote", ['revision' => 1, 'base_amount_mxn' => '0.001'] + $data)->assertUnprocessable();
        if ($currency !== 'MXN') {
            $this->postJson("$url/quote", ['revision' => 1] + $data)->assertJsonValidationErrors('exchange_rate');
        }
        if ($currency !== 'MXN') {
            $this->postJson("$url/quote", ['revision' => 1, 'exchange_rate' => '0'] + $data)->assertJsonValidationErrors('exchange_rate');
            $this->postJson("$url/quote", ['revision' => 1, 'exchange_rate' => '0.000001',
                'base_amount_mxn' => '9999999999.99'] + $data)->assertJsonValidationErrors('base_amount_mxn');
        }
        $data += ['exchange_rate' => $rate];
        $proposal = ['revision' => 1] + $data;
        $this->postJson("$url/quote", ['currency' => 'CAD', 'amount' => '1'] + $proposal)
            ->assertJsonValidationErrors(['currency', 'amount']);
        $this->actingAs($client)->postJson("$url/quote", $proposal)->assertForbidden();
        $this->actingAs($author)->postJson("$url/quote", $proposal)->assertOk();
        $this->assertDatabaseHas('project_quotes', ['request_id' => $id, 'currency' => $currency,
            'base_mxn_cents' => 1800005, 'amount_cents' => $firstCents]);
        $this->postJson("$url/publish", ['revision' => 2])->assertForbidden();
        $this->actingAs($client)->getJson('/api/requests')->assertJsonCount(0, 'requests.0.quotes')->assertJsonCount(0, 'candidates');
        $this->actingAs($manager)->postJson("$url/publish", ['revision' => 2])->assertOk();
        $first = $this->actingAs($client)->getJson('/api/requests')->assertJsonPath('requests.0.quotes.0.currency', $currency)->assertJsonPath('requests.0.quotes.0.amount_cents', $firstCents)->assertJsonMissingPath('requests.0.quotes.0.base_mxn_cents')->json('requests.0.quotes.0.id');
        $reply = ['revision' => 3, 'decision' => 'changes', 'quote_id' => $first];
        $this->postJson("$url/respond", $reply)->assertJsonValidationErrors('feedback');
        $this->postJson("$url/respond", $reply + ['feedback' => 'Sin envíos'])->assertOk();
        $this->actingAs($author)->postJson("$url/quote", ['revision' => 4, 'scope' => 'Solo catálogo', 'base_amount_mxn' => '15500'] + $data)->assertOk();
        $this->actingAs($manager)->postJson("$url/publish", ['revision' => 5])->assertOk();
        $second = $this->actingAs($client)->getJson('/api/requests')->assertJsonPath('requests.0.quotes.1.feedback', 'Sin envíos')->json('requests.0.quotes.0.id');
        $accept = ['revision' => 6, 'quote_id' => $second, 'decision' => 'accepted'];
        $this->postJson("$url/respond", ['quote_id' => $first] + $accept)->assertConflict();
        $this->actingAs($other)->postJson("$url/respond", $accept)->assertForbidden();
        $this->actingAs($admin)->postJson("$url/deliver-manager", ['revision' => 6, 'manager_id' => $manager->id])->assertConflict();
        $this->actingAs($client)->postJson("$url/respond", $accept)->assertOk();
        $this->postJson("$url/respond", $accept)->assertConflict();
        $this->actingAs($manager)->postJson("$url/assign", ['revision' => 7])->assertForbidden();
        $this->actingAs($admin)->postJson("$url/assign", ['revision' => 7])->assertForbidden();
        $this->postJson("$url/deliver-manager", ['revision' => 7, 'manager_id' => $client->id])->assertUnprocessable();
        $this->postJson("$url/deliver-manager", ['revision' => 7, 'manager_id' => $manager->id])->assertOk();
        $this->getJson('/api/requests')->assertJsonMissingPath('requests.0.private_pay_plan');
        $plan = ['revision' => 8, 'workers' => [
            ['id' => $dev->id, 'rate' => '200.02', 'areas' => ['backend', 'pruebas']],
            ['id' => $partner->id, 'rate' => '135.50', 'areas' => ['pruebas']],
        ], 'tasks' => [
            ['title' => 'Implementar API', 'hours' => 12, 'area' => 'backend', 'due_on' => $data['delivery_on']],
            ['title' => 'Verificar catálogo', 'hours' => 4, 'area' => 'pruebas', 'due_on' => $data['delivery_on']],
        ]];
        $this->actingAs($stranger)->getJson('/api/requests')->assertJsonCount(0, 'requests');
        $this->getJson("$url/references")->assertNotFound();
        $this->postJson("$url/assign", $plan)->assertForbidden();
        $this->actingAs($manager)->getJson('/api/requests')->assertJsonPath('requests.0.delivery_manager_id', $manager->id);
        $bad = $plan;
        $bad['tasks'][0]['area'] = 'frontend';
        $this->postJson("$url/assign", $bad)->assertJsonValidationErrors('tasks.0.area');
        $bad = $plan;
        $bad['workers'][0]['rate'] = '10000.00';
        $this->postJson("$url/assign", $bad)->assertJsonValidationErrors('workers');
        $this->postJson("$url/assign", $plan)->assertOk();
        $this->getJson('/api/requests')->assertJsonPath('requests.0.delivery_tasks.0.assignee_id', $dev->id)
            ->assertJsonPath('requests.0.delivery_tasks.1.assignee_id', $partner->id)
            ->assertJsonMissingPath('requests.0.private_pay_plan');
        $this->getJson('/api/portal/pending-compensations')->assertForbidden();
        $this->actingAs($client)->getJson('/api/requests')->assertJsonCount(0, 'requests.0.delivery_tasks')->assertJsonMissingPath('requests.0.delivery_manager_id');
        $this->getJson('/api/portal/pending-compensations')->assertForbidden();
        $this->actingAs($author)->getJson('/api/portal/pending-compensations?user_id='.$dev->id)->assertJsonCount(0, 'payments');
        $expected = ['MXN' => 240024, 'USD' => 13298, 'EUR' => 11708][$currency];
        $this->actingAs($dev)->getJson('/api/portal/pending-compensations')->assertJsonCount(1, 'payments')
            ->assertJsonPath('payments.0.amount_cents', 240024)->assertJsonPath('payments.0.hours_hundredths', 1200)
            ->assertJsonPath('payments.0.currency', $currency)->assertJsonPath('payments.0.agreed_cents', $expected)
            ->assertJsonCount(1, 'payments.0.tasks')->assertJsonPath('payments.0.tasks.0.title', 'Implementar API');

        $this->getJson('/api/portal/projects')->assertOk()->assertJsonCount(0, 'work.projects')
            ->assertJsonCount(1, 'work.pending')->assertJsonPath('work.pending.0.payment.currency', $currency)
            ->assertJsonPath('work.pending.0.payment.agreed_cents', $expected)
            ->assertJsonPath('work.pending.0.tasks.0.title', 'Implementar API')
            ->assertJsonPath('work.pending.0.tasks.0.planned_hours', 12)->assertDontSee('Verificar catálogo');
        $this->actingAs($admin)->postJson("$url/start", ['revision' => 9])->assertForbidden();
        $this->actingAs($manager);
        $dev->update(['active' => false]);
        $this->postJson("$url/start", ['revision' => 9])->assertUnprocessable();
        $this->assertDatabaseCount('projects', 0);
        $dev->update(['active' => true]);
        $project = $this->postJson("$url/start", ['revision' => 9])->assertOk()->json('project_id');
        $this->postJson("$url/start", ['revision' => 9])->assertConflict();
        $this->actingAs($stranger)->getJson("/api/projects/$project/details")->assertNotFound();
        $this->assertDatabaseHas('project_milestones', ['project_id' => $project, 'assignee_id' => $partner->id, 'title' => 'Verificar catálogo']);
        $this->assertDatabaseCount('projects', 1);
        $this->assertDatabaseHas('projects', ['id' => $project, 'customer_id' => $client->customer_id, 'price_cents' => $acceptedPesos, 'status' => 'active']);
        $this->assertSame($data['delivery_on'], \App\Models\Project::findOrFail($project)->delivery_date->toDateString());
        $this->assertDatabaseCount('project_movements', 0);
        $event = \Illuminate\Support\Facades\DB::table('project_events')->where('project_id', $project)->where('action', 'request.started')->first();
        $auditQuote = json_decode($event->after, true)['quote'];
        $this->assertSame($currency, $auditQuote['currency']);
        $this->assertSame($acceptedCents, (int) $auditQuote['amount_cents']);
        $this->assertSame(1550000, (int) $auditQuote['base_mxn_cents']);
        $this->assertSame($acceptedPesos, (int) $auditQuote['mxn_cents']);
        $this->actingAs($author)->getJson("/api/portal/projects/$project")->assertNotFound();
        $this->actingAs($dev)->getJson("/api/portal/projects/$project")->assertOk()
            ->assertJsonCount(1, 'milestones')->assertJsonPath('milestones.0.title', 'Implementar API');
        $this->getJson('/api/portal/projects?user_id='.$partner->id)->assertOk()
            ->assertJsonCount(0, 'work.pending')->assertJsonCount(1, 'work.projects')
            ->assertJsonPath('work.projects.0.payment.agreed_cents', $expected)
            ->assertJsonPath('work.projects.0.payment.currency', $currency)
            ->assertJsonPath('work.projects.0.tasks.0.title', 'Implementar API')
            ->assertDontSee('Verificar catálogo');
        $otherStage = \Illuminate\Support\Facades\DB::table('project_milestones')->where('assignee_id', $partner->id)->value('id');
        $this->patchJson("/api/portal/projects/$project/milestones/$otherStage", ['revision' => 0, 'title' => 'No', 'status' => 'active'])
            ->assertForbidden();
        $this->getJson('/api/portal/pending-compensations')->assertJsonCount(0, 'payments');
        $this->getJson("/api/portal/projects/$project/my-pay")->assertJsonPath('payment.amount_cents', 240024)
            ->assertJsonPath('payment.available_agreed_cents', 0)->assertJsonPath('payment.agreed_cents', $expected)->assertJsonPath('payment.paid_at', null);
        $this->actingAs($admin)->getJson("/api/projects/$project/team-pay")->assertNotFound();
        $this->actingAs($client)->getJson("/api/portal/projects/$project")->assertOk()->assertDontSee('240024');
        $this->getJson("/api/portal/projects/$project/my-pay")->assertForbidden();
        $this->getJson('/api/portal/projects')->assertOk()->assertJsonMissingPath('work')->assertDontSee('240024');
        $half = intdiv($acceptedPesos, 2);
        \Illuminate\Support\Facades\DB::table('project_movements')->insert([
            'project_id' => $project, 'kind' => 'advance', 'concept' => 'Anticipo de prueba',
            'occurred_on' => today()->toDateString(), 'original_cents' => $half, 'mxn_cents' => $half,
        ]);
        $this->actingAs($dev)->getJson("/api/portal/projects/$project/my-pay")
            ->assertJsonPath('payment.available_agreed_cents', intdiv($expected * $half, $acceptedPesos))
            ->assertJsonPath('payment.paid_at', null);
    }

    public function test_past_delivery_requires_new_quote_and_fresh_acceptance(): void
    {
        $this->postJson('/api/register', ['role' => 'cliente', 'name' => 'Cliente', 'email' => 'inicio@example.test', 'password' => 'testing123', 'password_confirmation' => 'testing123'])->assertCreated();
        $client = auth()->user();
        $admin = $this->user('administrador');
        $author = $this->user('colaborador');
        $id = $this->postJson('/api/requests', ['title' => 'Portal', 'payment_currency' => 'MXN', 'brief' => 'Ventas'])->assertCreated()->json('id');
        $url = "/api/requests/$id";
        $this->actingAs($admin)->postJson("$url/review", ['revision' => 0, 'estimator_id' => $author->id])->assertOk();
        $this->actingAs($author)->postJson("$url/quote", ['revision' => 1, 'base_amount_mxn' => '100', 'scope' => 'Sitio', 'delivery_on' => today()->toDateString()])->assertOk();
        $this->actingAs($admin)->postJson("$url/publish", ['revision' => 2])->assertOk();
        $quote = $this->actingAs($client)->getJson('/api/requests')->json('requests.0.quotes.0.id');
        $this->postJson("$url/respond", ['revision' => 3, 'decision' => 'accepted', 'quote_id' => $quote])->assertOk();
        $manager = $this->user('gestor');
        $this->actingAs($admin)->postJson("$url/deliver-manager", ['revision' => 4, 'manager_id' => $manager->id])->assertOk();
        $this->postJson("$url/renew", ['revision' => 5])->assertConflict();
        $this->travel(2)->days();
        $this->actingAs($manager)->postJson("$url/assign", ['revision' => 5])->assertConflict();
        $this->actingAs($admin)->postJson("$url/renew", ['revision' => 5])->assertOk();
        $this->actingAs($manager)->postJson("$url/assign", ['revision' => 6])->assertConflict();
        $this->assertDatabaseHas('project_requests', ['id' => $id, 'status' => 'reviewing', 'team' => null]);
        $this->assertDatabaseHas('project_quotes', ['id' => $quote, 'status' => 'accepted']);
        $this->assertDatabaseCount('projects',0);
    }
}
