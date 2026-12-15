<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_rejects_invalid_passwords_before_creating_a_customer(): void
    {
        $base = ['role' => 'cliente', 'email' => 'cliente@example.test', 'name' => 'Ana'];
        foreach (['        ', 'abcd123', str_repeat('ñ', 37), "abcdefgh\0"] as $password) {
            $this->postJson('/api/register', $base + ['password' => $password, 'password_confirmation' => $password])
                ->assertUnprocessable()->assertJsonValidationErrors('password');
        }
        $this->postJson('/api/register', $base + ['password' => 'abcdefgh', 'password_confirmation' => 'abcdefgH'])
            ->assertUnprocessable()->assertJsonPath('errors.password.0', 'Las contraseñas no coinciden.');
        $this->assertDatabaseCount('customers', 0);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_admin_creation_uses_the_same_byte_limit(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'administrador', 'active' => true]));
        $base = ['role' => 'usuario', 'email' => 'test@example.test', 'name' => 'Ana'];
        $this->postJson('/api/users', $base + ['password' => str_repeat('ñ', 37)])
            ->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->postJson('/api/users', $base + ['password' => str_repeat('ñ', 36)])->assertCreated();
    }
}
