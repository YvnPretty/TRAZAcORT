<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class QuoteEstimateAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_calculate_without_writing_financial_records(): void
    {
        $path = '/api/quote-estimate';
        $data = ['lines' => [['role' => 'QA', 'hours' => 2, 'rate' => '100.50']],
            'complexity' => 'low', 'overhead' => 0, 'margin' => 25];
        $this->postJson($path, $data)->assertUnauthorized();
        foreach (['cliente', 'gestor', 'usuario', 'auditor'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role, 'active' => true]))->postJson($path, $data)->assertForbidden();
        }
        $this->actingAs(User::factory()->create(['role' => 'administrador', 'active' => true]));
        $this->postJson($path, $data)->assertOk()->assertJsonPath('price_cents', 26800);
        foreach (['MXN', 'USD', 'EUR'] as $currency) {
            $this->postJson($path, ['currency' => $currency] + $data)->assertOk()
                ->assertJsonPath('currency', $currency)->assertJsonPath('price_cents', 26800);
        }
        $this->postJson($path, ['currency' => 'CAD'] + $data)->assertJsonValidationErrors('currency');
        $this->postJson($path, ['margin' => 100] + $data)->assertUnprocessable()->assertJsonValidationErrors('margin');
        $this->assertDatabaseEmpty('projects');
        $this->assertDatabaseEmpty('project_movements');
    }
}
