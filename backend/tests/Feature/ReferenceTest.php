<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;
use ZipArchive;

class ReferenceTest extends TestCase
{
    use RefreshDatabase;

    private function client(): User
    {
        $this->postJson('/api/register', ['role' => 'cliente', 'name' => 'Luna', 'email' => 'luna@example.test', 'password' => 'testing123', 'password_confirmation' => 'testing123'])->assertCreated();

        return auth()->user();
    }

    private function presentation(): UploadedFile
    {
        $file = UploadedFile::fake()->create('referencia.pptx');
        $zip = new ZipArchive;
        $zip->open($file->getPathname(), ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach (['[Content_Types].xml', 'ppt/presentation.xml', 'ppt/slides/slide1.xml'] as $path) {
            $zip->addFromString($path, '<example/>');
        }
        $zip->close();

        return $file;
    }

    public function test_material_follows_request_and_only_current_team_and_owner_can_read_it(): void
    {
        $client = $this->client();
        $admin = User::factory()->create(['role' => 'administrador', 'active' => true]);
        $staff = User::factory()->create(['role' => 'colaborador', 'active' => true]);
        $dev = User::factory()->create(['role' => 'usuario', 'active' => true]);
        $other = User::factory()->create(['role' => 'cliente', 'customer_id' => $client->customer_id, 'active' => true]);
        $pdf = "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF";
        $id = $this->postJson('/api/requests', ['title' => 'Luna', 'payment_currency' => 'MXN', 'brief' => 'Agenda', 'github' => 'https://github.com/octocat/Hello-World', 'files' => [UploadedFile::fake()->createWithContent('guía.pdf', $pdf), $this->presentation()]])->assertCreated()->json('id');
        $root = "/api/requests/$id";
        $ref = "$root/references";
        $items = $this->getJson($ref)->assertOk()->assertJsonCount(3, 'items')->assertJsonMissingPath('items.0.payload')->json('items');
        $file = $items[1]['id'];
        $this->get("$ref/$file?preview=1")->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertContent($pdf);
        $this->get("$ref/".$items[0]['id'])->assertDownload('referencia.pptx');
        $this->actingAs($other)->getJson("$ref/$file")->assertNotFound();
        $this->actingAs($other)->postJson($ref, ['github' => 'https://github.com/a/b'])->assertNotFound();
        $this->actingAs($staff)->getJson($ref)->assertNotFound();
        $this->actingAs($admin)->getJson($ref)->assertOk();
        $this->postJson($ref, ['github' => 'https://github.com/a/b'])->assertForbidden();
        $this->postJson("$root/review", ['revision' => 0, 'estimator_id' => $staff->id])->assertOk();
        $this->actingAs($staff)->get("$ref/$file")->assertOk();
        $this->postJson("$root/quote", ['revision' => 1, 'scope' => 'Agenda', 'base_amount_mxn' => '18000', 'delivery_on' => today()->addWeek()->toDateString()])->assertOk();
        $this->actingAs($admin)->postJson("$root/publish", ['revision' => 2])->assertOk();
        $quote = $this->actingAs($client)->getJson('/api/requests')->json('requests.0.quotes.0.id');
        $this->postJson("$root/respond", ['revision' => 3, 'decision' => 'accepted', 'quote_id' => $quote])->assertOk();
        $manager = User::factory()->create(['role' => 'gestor', 'active' => true]);
        $this->actingAs($admin)->postJson("$root/deliver-manager", ['revision' => 4, 'manager_id' => $manager->id])->assertOk();
        $this->actingAs($manager)->postJson("$root/assign", ['revision' => 5,
            'workers' => [['id' => $dev->id, 'rate' => '250', 'areas' => ['frontend']]],
            'tasks' => [['title' => 'Agenda', 'area' => 'frontend', 'hours' => 6, 'due_on' => today()->addWeek()->toDateString()]],
        ])->assertOk();
        $project = $this->postJson("$root/start", ['revision' => 6])->assertOk()->json('project_id');
        $path = "/api/projects/$project/references";
        $this->actingAs($dev)->get("$path/$file")->assertContent($pdf);
        $this->actingAs($staff)->getJson("$ref/$file")->assertNotFound();
        $this->actingAs($other)->getJson("$path/$file")->assertNotFound();
        $this->actingAs($client)->postJson($path, ['github' => 'https://github.com/a/b'])->assertCreated()->assertJsonCount(4, 'items');
        $this->actingAs($admin)->getJson($ref)->assertJsonCount(4, 'items');
    }

    public function test_invalid_references_roll_back_the_entire_request(): void
    {
        $this->client();
        $base = ['title' => 'Prueba', 'brief' => 'Prueba'];
        foreach ([['github' => 'https://github.com.bad.test/a/b'], ['github' => 'https://github.com/a/b?token=x'], ['files' => [UploadedFile::fake()->createWithContent('guia.pdf', '<html>')]], ['files' => [UploadedFile::fake()->createWithContent('a.pptx', 'abc')]], ['files' => [UploadedFile::fake()->create('big.pdf', 8193)]]] as $bad) {
            $this->postJson('/api/requests', $base + $bad)->assertUnprocessable();
        }
        $this->assertDatabaseCount('project_requests',0);
        $this->assertDatabaseCount('project_references',0);
    }
}
