<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('github_connections', function (Blueprint $t) {
            $t->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('github_id')->unique();
            $t->string('login', 100);
            $t->text('token');
            $t->timestamps();
        });
        Schema::create('project_repository_proposals', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('repository', 150);
            $t->string('branch', 100);
            $t->timestamps();
            $t->unique(['project_id', 'user_id', 'repository'], 'project_repo_proposal_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_repository_proposals');
        Schema::dropIfExists('github_connections');
    }
};
