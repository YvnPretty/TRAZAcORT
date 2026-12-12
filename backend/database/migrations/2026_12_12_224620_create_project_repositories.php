<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_repositories', function (Blueprint $t) {
            $t->foreignId('project_id')->primary()->constrained()->restrictOnDelete();
            $t->string('repository', 150);
            $t->string('branch', 100);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_repositories');
    }
};
