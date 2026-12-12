<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_budget_versions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->restrictOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedInteger('number');
            $t->string('label', 100);
            $t->string('note', 300)->nullable();
            $t->string('actor');
            $t->json('totals');
            $t->json('items');
            $t->timestamp('created_at');
            $t->unique(['project_id', 'number'], 'project_budget_version_number_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_budget_versions');
    }
};
