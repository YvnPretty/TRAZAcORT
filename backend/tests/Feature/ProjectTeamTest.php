<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ProjectTeamTest extends TestCase
{
    use RefreshDatabase;

    public function test_client_code_requires_both_ownership_and_explicit_release(): void
    {
        [$project, $owner] = $this->project('Own');
        [, $other] = $this->project('Other');
        $sha = str_repeat('b', 40);
        Http::preventStrayRequests();
        Http::fake([
            'https://api.github.com/repos/Test/Code/commits*' => Http::response([[
                'sha' => $sha, 'commit' => ['message' => 'Actualización', 'author' => ['name' => 'Equipo']],
            ]]),
            'https://api.github.com/repos/Test/Code/contents/index.php*' => Http::response([
                'type' => 'file', 'size' => 10, 'encoding' => 'base64', 'content' => base64_encode('PHP source'),
            ]),
        ]);
        $id = $project->id;
        $root = "/api/portal/projects/$id";
        $repo = ['repository' => 'Test/Code', 'branch' => 'main'];
        $admin = $this->user('administrador');
        $client = $this->user('cliente', $owner->id);
        $this->actingAs($admin)->putJson("/api/projects/$id/repository", $repo)->assertOk();
        $this->actingAs($client)->getJson($root)->assertOk()->assertJsonPath('code', false);
        $this->getJson("$root/repository/commits")->assertNotFound();
        $this->actingAs($admin)->putJson("/api/projects/$id/repository", $repo + ['client_visible' => true])->assertOk();
        $this->actingAs($client)->getJson($root)->assertOk()->assertJsonPath('code', true);
        $this->getJson("$root/repository/commits")->assertOk()->assertJsonPath('commits.0.sha', $sha);
        $this->getJson("$root/repository/source?commit=$sha&path=index.php")->assertOk()->assertJsonPath('text', 'PHP source');
        $this->getJson("/api/projects/$id/repository/commits")->assertForbidden();
        $this->actingAs($this->user('cliente', $other->id))->getJson("$root/repository/source?commit=$sha&path=index.php")
            ->assertNotFound();
        $this->actingAs($admin)->putJson("/api/projects/$id/repository", $repo + ['client_visible' => false])->assertOk();
        $this->actingAs($client)->getJson("$root/repository/source?commit=$sha&path=index.php")->assertNotFound();
    }

    public function test_collaborator_is_scoped_to_membership_and_cannot_access_finance(): void
    {
        [$own] = $this->project('Assigned');
        [$other] = $this->project('Other');
        $admin = $this->user('administrador');
        $member = $this->user('colaborador');
        $root = "/api/portal/projects/{$own->id}";
        $team = "/api/projects/{$own->id}/team";
        $this->actingAs($member)->getJson('/api/portal/projects')->assertJsonCount(0, 'projects');
        $this->postJson($team, ['user_id' => $member->id])->assertForbidden();
        $this->actingAs($admin)->postJson($team, ['user_id' => $member->id])->assertOk();
        $this->actingAs($member)->getJson('/api/portal/projects')->assertJsonCount(1, 'projects');
        $this->getJson($root)->assertOk()->assertJsonMissingPath('totals');
        $this->postJson("$root/milestones", ['title' => 'Mi etapa', 'status' => 'active'])->assertCreated();
        $this->postJson("$root/messages", ['body' => 'Nota del equipo', 'visibility' => 'internal'])->assertCreated();
        $this->getJson("/api/portal/projects/{$other->id}")->assertNotFound();
        $this->getJson("/api/projects/{$own->id}/details")->assertForbidden();
        $this->actingAs($admin)->deleteJson("$team/{$member->id}")->assertOk();
        $this->actingAs($member)->getJson($root)->assertNotFound();
    }

    public function test_usuario_uses_programmer_view_and_only_sees_assigned_projects(): void
    {
        [$own] = $this->project('Usuario asignado');
        [$other] = $this->project('Usuario sin acceso');
        $admin = $this->user('administrador');
        $member = $this->user('usuario');
        $root = "/api/portal/projects/{$own->id}";
        $team = "/api/projects/{$own->id}/team";

        $this->actingAs($member)->getJson('/api/portal/projects')->assertOk()->assertJsonCount(0, 'projects');
        $this->actingAs($admin)->postJson($team, ['user_id' => $member->id])->assertOk()
            ->assertJsonFragment(['id' => $member->id, 'name' => $member->name, 'email' => $member->email]);
        $this->actingAs($member)->getJson('/api/portal/projects')->assertOk()->assertJsonCount(1, 'projects');
        $this->getJson($root)->assertOk()->assertJsonMissingPath('totals');
        $this->postJson("$root/milestones", ['title' => 'Etapa usuario', 'status' => 'active'])->assertCreated();
        $this->getJson("/api/portal/projects/{$other->id}")->assertNotFound();
        $this->getJson("/api/projects/{$own->id}/details")->assertForbidden();
    }

    private function project(string $name): array
    {
        $owner = Customer::create(['name' => $name, 'phone' => '5550100200', 'active' => true]);
        return [Project::create(['name' => $name, 'customer_id' => $owner->id, 'status' => 'active']), $owner];
    }

    private function user(string $role, ?int $owner = null): User
    {
        return User::factory()->create(['role' => $role, 'customer_id' => $owner, 'active' => true]);
    }
}

