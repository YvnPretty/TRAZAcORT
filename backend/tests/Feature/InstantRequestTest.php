<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

final class InstantRequestTest extends TestCase
{
    use RefreshDatabase;

    private function client(?Customer $customer = null): User
    {
        $customer ??= Customer::create(['name' => 'Prueba', 'active' => true]);

        return User::factory()->create(['role' => 'cliente', 'active' => true, 'customer_id' => $customer->id]);
    }

    private function draft(): array
    {
        return [
            'title' => 'Portal de ensayo', 'brief' => 'Descripción de prueba',
            'project_type' => 'portal', 'features' => ['accounts', 'reports'],
            'github' => 'https://github.com/octocat/Hello-World',
            'links' => ['https://www.example.test/prototipo'],
            'files' => [UploadedFile::fake()->createWithContent('alcance.pdf', "%PDF-1.4\n%%EOF")],
        ];
    }

    public function test_preview_does_not_make_projects_and_converts_the_same_scope(): void
    {
        $url = '/api/requests/instant/preview';
        $draft = $this->draft();
        $this->postJson($url, $draft)->assertUnauthorized();
        $this->actingAs(User::factory()->create(['role' => 'gestor', 'active' => true]))->postJson($url, $draft)->assertForbidden();
        $this->actingAs($this->client());
        $base = $this->postJson($url, $draft + ['payment_currency' => 'MXN'])->assertOk()
            ->assertJsonPath('quote.demo', true)->json('quote.amount_cents');
        $this->assertGreaterThan(0, $base);
        foreach (['USD' => 18, 'EUR' => 20.5] as $currency => $rate) {
            $this->postJson($url, $draft + ['payment_currency' => $currency])->assertOk()
                ->assertJsonPath('quote.currency', $currency)
                ->assertJsonPath('quote.amount_cents', (int) round($base / $rate));
        }
        $this->postJson($url, $draft + ['payment_currency' => 'GBP'])->assertJsonValidationErrors('payment_currency');
        $this->postJson($url, ['features' => ['inventado']] + $draft + ['payment_currency' => 'MXN'])->assertJsonValidationErrors('features.0');
        $this->postJson($url, ['github' => 'https://example.test/x'] + $draft + ['payment_currency' => 'MXN'])->assertJsonValidationErrors('github');
        $this->postJson($url, ['files' => [UploadedFile::fake()->createWithContent('falso.pdf', 'no es pdf')]] + $draft + ['payment_currency' => 'MXN'])->assertJsonValidationErrors('files');
        $this->postJson($url, ['links' => ['http://example.test/plano']] + $draft + ['payment_currency' => 'MXN'])->assertJsonValidationErrors('links.0');
        $this->assertDatabaseEmpty('project_requests');
        $this->assertDatabaseEmpty('project_quotes');
        $this->assertDatabaseEmpty('project_references');
    }

    public function test_accept_requires_the_same_customer_and_scope_and_payment_is_only_demo(): void
    {
        $client = $this->client();
        $other = $this->client();
        $prefix = '/api/requests/instant';
        $data = $this->draft() + ['payment_currency' => 'EUR'];
        $this->actingAs($client);
        $response = $this->postJson("$prefix/preview", $data)->assertOk();
        $data['proof'] = $response->json('proof');
        $this->actingAs($other)->postJson("$prefix/accept", $data)->assertForbidden();
        $this->actingAs($client)->postJson("$prefix/accept", ['payment_currency' => 'USD'] + $data)->assertUnprocessable();
        $this->postJson("$prefix/accept", ['proof' => 'fake'] + $data)->assertUnprocessable();
        $id = $this->postJson("$prefix/accept", $data)->assertCreated()->json('id');
        $this->postJson("$prefix/accept", $data)->assertOk()->assertJsonPath('id', $id);
        $this->assertDatabaseCount('project_requests', 1);
        $this->assertDatabaseCount('project_references', 3);
        $this->assertDatabaseHas('project_quotes', ['request_id' => $id, 'currency' => 'EUR',
            'amount_cents' => $response->json('quote.amount_cents')]);
        $this->getJson('/api/requests')->assertJsonPath('requests.0.instant_payment', 'pending')
            ->assertJsonPath('requests.0.quotes.0.currency', 'EUR')->assertJsonMissingPath('requests.0.quotes.0.base_mxn_cents');
        $this->actingAs($other)->postJson("/api/requests/$id/simulate-payment")->assertNotFound();
        $this->actingAs($client)->postJson("/api/requests/$id/simulate-payment")->assertOk()->assertJsonPath('charged', false);
        $this->postJson("/api/requests/$id/simulate-payment")->assertOk()->assertJsonPath('status', 'simulated');
        $this->getJson('/api/requests')->assertJsonPath('requests.0.instant_payment', 'simulated');
        $this->actingAs(User::factory()->create(['role' => 'administrador', 'active' => true]))
            ->postJson("/api/requests/$id/deliver-manager", ['revision' => 0])->assertConflict();
        $this->assertDatabaseEmpty('projects');
        $this->assertDatabaseEmpty('project_movements');
    }
}
