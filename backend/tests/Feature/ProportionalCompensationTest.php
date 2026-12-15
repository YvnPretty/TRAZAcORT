<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ProportionalCompensationTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_valid_collections_release_each_agreed_amount_up_to_the_cap(): void
    {
        $client = Customer::create(['name' => 'Comprador demo', 'active' => true]);
        $project = Project::create(['customer_id' => $client->id, 'name' => 'Portal', 'status' => 'active']);
        $admin = User::factory()->create(['role' => 'administrador', 'active' => true]);
        $person = User::factory()->create(['role' => 'colaborador', 'active' => true]);
        $manage = "/api/projects/{$project->id}";
        $own = "/api/portal/projects/{$project->id}/my-pay";
        $this->actingAs($admin)->postJson("$manage/team", ['user_id' => $person->id])->assertOk();
        $this->putJson("$manage/team-pay/{$person->id}", ['revision' => 0, 'action' => 'agree', 'amount' => '5000.01'])->assertOk();
        $movement = ['concept' => 'Prueba', 'occurred_on' => '2025-01-01'];
        $this->postJson("$manage/movements", $movement + ['kind' => 'advance', 'currency' => 'USD', 'exchange_rate' => '20', 'amount' => '200'])->assertCreated();
        $this->actingAs($person)->getJson($own)->assertJsonPath('payment.available_cents', 0)->assertJsonPath('payment.awaiting_contract_price', true);
        $this->actingAs($admin)->putJson("$manage/plan", ['price' => '10000', 'budget' => '8000', 'revision' => 0])->assertOk();
        $this->postJson("$manage/movements", $movement + ['kind' => 'invoice', 'currency' => 'MXN', 'amount' => '10000'])->assertCreated();
        $this->actingAs($person)->getJson($own)->assertJsonPath('payment.available_cents', 200000)
            ->assertJsonPath('payment.unreleased_cents', 300001)->assertJsonMissingPath('payment.collected_cents')
            ->assertJsonMissingPath('payment.price_cents')->assertJsonPath('payment.paid_at', null);
        $payment = $this->actingAs($admin)->postJson("$manage/movements", $movement + ['kind' => 'payment', 'currency' => 'MXN', 'amount' => '7000'])->assertCreated()->json('id');
        $this->actingAs($person)->getJson($own)->assertJsonPath('payment.available_cents', 500001);
        $this->actingAs($admin)->postJson("$manage/movements/$payment/void", ['reason' => 'Captura equivocada'])->assertOk();
        $this->actingAs($person)->getJson($own)->assertJsonPath('payment.available_cents', 200000);
    }

    public function test_demo_does_not_release_payments_even_for_assigned_programmers(): void
    {
        $customer = Customer::create(['name' => 'Demo', 'active' => true]);
        $manager = User::factory()->create(['role' => 'gestor', 'active' => true]);
        $admin = User::factory()->create(['role' => 'administrador', 'active' => true]);
        $worker = User::factory()->create(['role' => 'usuario', 'active' => true]);
        $project = Project::create(['customer_id' => $customer->id, 'name' => 'Demo', 'status' => 'active']);
        $project->forceFill(['demo_manager_id' => $manager->id])->save();
        $url = "/api/projects/{$project->id}";
        $this->actingAs($admin)->postJson("$url/team", ['user_id' => $worker->id])->assertOk();
        $this->putJson("$url/team-pay/{$worker->id}", ['action' => 'agree', 'amount' => 1000, 'revision' => 0])->assertNotFound();
        $this->actingAs($worker)->getJson("/api/portal/projects/{$project->id}/my-pay")->assertNotFound();
    }
}
