<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GitHubPickerTest extends TestCase
{
    use RefreshDatabase;

    public function test_oauth_uses_pkce_encrypts_the_token_and_rejects_replay(): void
    {
        $project = $this->project();
        $user = User::factory()->create(['role' => 'gestor', 'active' => true]);
        $project->forceFill(['manager_id' => $user->id])->save();
        config(['services.github_repositories' => [
            'id' => 'demo-client', 'secret' => 'example-secret', 'callback' => 'https://local.test/api/github/callback',
        ]]);
        Http::preventStrayRequests();
        Http::fake([
            'https://github.com/login/oauth/access_token' => Http::response(['access_token' => 'test-token']),
            'https://api.github.com/user' => Http::response(['id' => 25, 'login' => 'original']),
        ]);
        $this->get('/api/github/callback?code=one')->assertRedirect('/?github=expired');
        $url = $this->actingAs($user)->postJson('/api/github/connect', ['project_id' => $project->id])
            ->assertOk()->json('url');
        parse_str(parse_url($url, PHP_URL_QUERY), $flow);
        $this->assertSame('S256', $flow['code_challenge_method']);
        $this->assertSame('', $flow['scope']);
        $callback = '/api/github/callback?state='.$flow['state'].'&code=one';
        $this->get($callback)->assertRedirect('/?github_project='.$project->id.'&github=connected');
        $this->assertNotSame('test-token', DB::table('github_connections')->where('user_id', $user->id)->value('token'));
        Http::assertSent(fn ($request) => $request->url() === 'https://github.com/login/oauth/access_token' &&
            rtrim(strtr(base64_encode(hash('sha256', $request['code_verifier'], true)), '+/', '-_'), '=') === $flow['code_challenge']);
        $this->get($callback)->assertRedirect('/?github=expired');
    }

    public function test_collaborator_can_propose_own_public_repo_but_never_overwrites_project(): void
    {
        $project = $this->project();
        $member = User::factory()->create(['role' => 'colaborador', 'active' => true]);
        $manager = User::factory()->create(['role' => 'gestor', 'active' => true]);
        $project->forceFill(['manager_id' => $manager->id])->save();
        DB::table('github_connections')->insert(['user_id' => $member->id, 'github_id' => 25,
            'login' => 'original', 'token' => \Illuminate\Support\Facades\Crypt::encryptString('test-token')]);
        DB::table('project_repositories')->insert(['project_id' => $project->id,
            'repository' => 'acme/existing', 'branch' => 'main', 'client_visible' => true]);
        $repo = ['id' => 9, 'full_name' => 'original/acme', 'default_branch' => 'main', 'owner' => ['id' => 25],
            'private' => false, 'visibility' => 'public'];
        Http::preventStrayRequests();
        Http::fake([
            'https://api.github.com/user/repos*' => Http::response([$repo, array_replace($repo, ['id' => 10, 'private' => true])]),
            'https://api.github.com/repositories/9' => Http::response($repo),
            'https://api.github.com/repos/original/acme/commits*' => Http::response([]),
        ]);
        $id = $project->id;
        $url = "/api/portal/projects/$id/repository/pick";
        $this->actingAs($member)->postJson($url, ['repository_id' => 9])->assertNotFound();
        DB::table('project_members')->insert(['project_id' => $id, 'user_id' => $member->id]);
        $this->getJson('/api/github/repositories')->assertOk()->assertJsonCount(1, 'repos')->assertJsonMissingPath('token');
        $this->postJson($url, ['repository_id' => 9])->assertOk()->assertJsonPath('proposed', true);
        $this->assertDatabaseHas('project_repositories', ['project_id' => $id, 'repository' => 'acme/existing']);
        $proposal = DB::table('project_repository_proposals')->value('id');
        $approve = "/api/projects/$id/repository/proposals/$proposal";
        $this->postJson($approve)->assertForbidden();
        $this->actingAs($manager)->postJson($approve)->assertOk()->assertJsonPath('link.repository', 'original/acme')
            ->assertJsonPath('link.client_visible', false);
        $this->assertDatabaseCount('project_repository_proposals', 0);
    }

    private function project(): Project
    {
        $owner = Customer::create(['name' => 'Demo', 'phone' => '5550100200', 'active' => true]);

        return Project::create(['name' => 'Demo', 'status' => 'active', 'customer_id' => $owner->id]);
    }
}

