<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_detail_returns_project_count(): void
    {
        $customer = Customer::create(['name' => 'Acme']);
        Project::create([
            'customer_id' => $customer->id,
            'name' => 'Website',
            'status' => 'active',
        ]);

        $this->getJson("/api/customers/{$customer->id}")
            ->assertOk()
            ->assertJsonPath('name', 'Acme')
            ->assertJsonPath('projects_count', 1);
    }

    public function test_project_detail_includes_its_customer(): void
    {
        $customer = Customer::create(['name' => 'Acme']);
        $project = Project::create([
            'customer_id' => $customer->id,
            'name' => 'Website',
            'status' => 'active',
        ]);

        $this->getJson("/api/projects/{$project->id}")
            ->assertOk()
            ->assertJsonPath('name', 'Website')
            ->assertJsonPath('customer.name', 'Acme');
    }
}
