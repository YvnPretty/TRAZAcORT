<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class LatestSessionTest extends TestCase
{
    use RefreshDatabase;

    public function test_latest_login_revokes_old_browser_on_protected_routes(): void
    {
        $user = User::factory()->create(['active' => true, 'role' => 'administrador']);
        $other = User::factory()->create(['active' => true, 'role' => 'administrador']);
        $first = $this->login($user);
        $independent = $this->login($other);

        $this->requestFrom($first, 'GET', '/api/users')->assertOk();
        $second = $this->login($user);
        $this->assertNotSame($first, $second);

        $this->requestFrom($first, 'GET', '/api/users')
            ->assertUnauthorized()->assertJsonPath('code', 'SESSION_REPLACED');
        $this->requestFrom($second, 'GET', '/api/users')->assertOk();
        $this->requestFrom($independent, 'GET', '/api/users')->assertOk();

        $this->requestFrom($second, 'DELETE', '/api/session')->assertOk()->assertJsonPath('user', null);
        $this->requestFrom($first, 'GET', '/api/users')->assertUnauthorized();
    }

    public function test_wrong_password_does_not_revoke_the_active_browser(): void
    {
        $user = User::factory()->create(['active' => true, 'role' => 'administrador']);
        $first = $this->login($user);

        $this->requestFrom(null, 'POST', '/api/session', [
            'email' => $user->email, 'password' => 'incorrecta',
        ])->assertUnprocessable();

        $this->requestFrom($first, 'GET', '/api/session')->assertOk()->assertJsonPath('user.id', $user->id);
    }

    private function login(User $user): string
    {
        $response = $this->requestFrom(null, 'POST', '/api/session', [
            'email' => $user->email, 'password' => 'password',
        ])->assertOk()->assertJsonPath('user.id', $user->id);

        return $response->getCookie(config('session.cookie'), false)->getValue();
    }

    private function requestFrom(?string $cookie, string $method, string $url, array $data = []): TestResponse
    {
        Auth::forgetGuards();
        $cookies = $cookie === null ? [] : [config('session.cookie') => $cookie];

        return $this->call($method, $url, $data, $cookies, [], [
            'HTTP_ACCEPT' => 'application/json',
        ]);
    }
}
