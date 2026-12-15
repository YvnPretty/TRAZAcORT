<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Project;
use App\Models\User;
use App\Support\GitHubCommitFeed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ProjectRepositoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_commit_feed_recovers_from_one_interrupted_connection(): void
    {
        Http::preventStrayRequests();
        Http::fake(['https://api.github.com/repos/Equipo/Recuperacion/commits*' => Http::sequence()
            ->pushFailedConnection()->push([])]);
        $feed = GitHubCommitFeed::load('Equipo/Recuperacion', 'main');
        $this->assertSame([], $feed['commits']);
        Http::assertSequencesAreEmpty();
    }

    public function test_public_repository_feed_stays_internal_and_preserves_github_authorship(): void
    {
        Http::preventStrayRequests();
        $sha = str_repeat('a', 40);
        Http::fake(['https://api.github.com/repos/Equipo/Proyecto/commits*' => Http::response([[
            'sha' => $sha, 'html_url' => 'https://example.test/ignore',
            'author' => ['login' => 'autor-real'],
            'commit' => ['message' => "Entrega inicial\nDetalles privados del ejemplo",
                'author' => ['name' => 'Autor original', 'email' => 'no-mostrar@example.test', 'date' => '2026-01-01T10:00:00Z']],
        ]]),
            'https://api.github.com/repos/Equipo/Proyecto/contents/src/main.js*' => Http::response([
                'type' => 'file', 'size' => 17, 'encoding' => 'base64', 'content' => base64_encode('console.log("ok")'),
            ]),
            'https://api.github.com/repos/Equipo/Proyecto/contents?*' => Http::response([
                ['type' => 'dir', 'path' => 'src', 'name' => 'src'],
                ['type' => 'file', 'path' => '.env', 'name' => '.env'],
            ]),
        ]);
        $owner = Customer::create(['name' => 'Demo', 'phone' => '5550100200', 'active' => true]);
        $project = Project::create(['name' => 'Proyecto', 'customer_id' => $owner->id, 'status' => 'active']);
        $path = "/api/projects/{$project->id}/repository";
        $this->getJson($path)->assertUnauthorized();
        $this->actingAs(User::factory()->create(['role' => 'gestor', 'active' => true]));
        $this->putJson($path, ['repository' => 'https://example.test/Equipo/Proyecto', 'branch' => 'main'])->assertUnprocessable();
        $this->putJson($path, ['repository' => 'https://github.com/Equipo/Proyecto.git', 'branch' => 'feature/login'])
            ->assertOk()->assertJsonPath('link.repository', 'Equipo/Proyecto')->assertJsonPath('link.branch', 'feature/login');
        Http::assertSent(fn ($request) => str_contains(urldecode($request->url()), 'sha=feature/login'));
        $this->getJson($path.'/commits')->assertOk()->assertJsonPath('commits.0.author', 'Autor original')
            ->assertJsonPath('commits.0.github_login', 'autor-real')->assertJsonPath('commits.0.title', 'Entrega inicial')
            ->assertJsonPath('commits.0.url', 'https://github.com/Equipo/Proyecto/commit/'.$sha)
            ->assertJsonMissingPath('commits.0.email');
        Http::assertSentCount(1);
        $this->getJson($path.'/source?commit='.$sha)->assertOk()->assertJsonPath('kind', 'directory')
            ->assertJsonCount(1, 'entries')->assertJsonPath('entries.0.path', 'src');
        $this->getJson($path.'/source?commit='.$sha.'&path=src/main.js')->assertOk()
            ->assertJsonPath('kind', 'file')->assertJsonPath('text', 'console.log("ok")');
        $this->getJson($path.'/source?commit='.$sha.'&path=.env')->assertForbidden();
        $this->getJson($path.'/source?commit='.$sha.'&path=../README.md')->assertUnprocessable();
        $this->getJson("/api/audit/projects/{$project->id}")->assertOk()->assertJsonPath('events.0.action', 'repository.linked');

        $this->actingAs(User::factory()->create(['role' => 'cliente', 'active' => true, 'customer_id' => $owner->id]));
        $this->getJson($path.'/commits')->assertForbidden();
        $this->getJson($path.'/source?commit='.$sha)->assertForbidden();
        $this->getJson("/api/portal/projects/{$project->id}")->assertOk()->assertJsonMissingPath('project.repository');
    }
}
