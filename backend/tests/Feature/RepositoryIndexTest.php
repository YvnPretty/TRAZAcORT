<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Project;
use App\Models\User;
use App\Support\RepositoryIndex;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RepositoryIndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_index_filters_secrets_and_special_git_objects(): void
    {
        $sha = str_repeat('a', 40);
        $tree = "040000 tree $sha\tfrontend\0"."100644 blob $sha\tfrontend/app.jsx\0"
            ."100644 blob $sha\tfrontend/.env\0"."120000 blob $sha\tshortcut\0"
            ."160000 commit $sha\tvendor\0"."100644 blob $sha\ta\\b\0";
        $parsed = RepositoryIndex::parse($tree, fn ($component) => $component === '.env');
        $this->assertSame(['frontend' => 'dir', 'frontend/app.jsx' => 'file'], (array) $parsed['paths']);
        $this->assertFalse($parsed['limited']);
    }

    public function test_shared_index_and_file_cache_preserve_project_permissions(): void
    {
        Http::preventStrayRequests();
        $customer = Customer::create(['name' => 'Demo', 'phone' => '5550100200', 'active' => true]);
        $project = Project::create(['name' => 'Demo', 'status' => 'active', 'customer_id' => $customer->id]);
        $user = User::factory()->create(['role' => 'cliente', 'active' => true, 'customer_id' => $customer->id]);
        $this->actingAs($user);
        DB::table('project_repositories')->insert([
            'project_id' => $project->id, 'repository' => 'Equipo/Repo', 'branch' => 'main', 'client_visible' => true,
        ]);
        $sha = str_repeat('b', 40);
        Cache::put(RepositoryIndex::key('Equipo/Repo', 'main', $sha), [
            'kind' => 'index', 'limited' => false, 'paths' => (object) ['src' => 'dir', 'src/app.js' => 'file'],
        ], 60);
        Http::fake(['https://raw.githubusercontent.com/*' => Http::response('const a = 1;')]);
        $uri = "/api/portal/projects/{$project->id}/repository/source?commit=$sha";
        $this->getJson($uri.'&mode=index')->assertOk()->assertJsonPath('paths.src', 'dir');
        $this->getJson($uri.'&mode=file&path=src')->assertUnprocessable();
        $this->getJson($uri.'&mode=file&path=README.md')->assertNotFound();
        $this->getJson($uri.'&mode=file&path=src/app.js')->assertOk()->assertJsonPath('text', 'const a = 1;');
        $this->getJson($uri.'&mode=file&path=src/app.js')->assertOk();
        Http::assertSentCount(1);
        DB::table('project_repositories')->where('project_id', $project->id)->update(['client_visible' => false]);
        $this->getJson($uri.'&mode=index')->assertNotFound();
        $this->getJson($uri.'&mode=file&path=src/app.js')->assertNotFound();
    }
}

