<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_movements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->restrictOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('kind', 20);
            $t->string('concept', 180);
            $t->date('occurred_on');
            $t->string('currency', 3)->default('MXN');
            $t->unsignedBigInteger('original_cents');
            $t->unsignedBigInteger('rate_units')->default(1000000);
            $t->unsignedBigInteger('mxn_cents');
            $t->unsignedInteger('percent_units')->nullable();
            $t->unsignedBigInteger('base_cents')->nullable();
            $t->timestamp('voided_at')->nullable();
            $t->string('void_reason', 180)->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['project_id', 'occurred_on']);
        });
        Schema::create('project_milestones', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->restrictOnDelete();
            $t->string('title', 120);
            $t->string('status', 20)->default('planning');
            $t->date('due_on')->nullable();
            $t->date('completed_on')->nullable();
            $t->unsignedInteger('planned_hours')->nullable();
            $t->unsignedInteger('actual_hours')->nullable();
            $t->timestamps();
        });
        Schema::create('project_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->restrictOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('actor', 255);
            $t->string('action', 40);
            $t->json('before')->nullable();
            $t->json('after');
            $t->timestamp('created_at')->useCurrent();
            $t->index(['project_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_events');
        Schema::dropIfExists('project_milestones');
        Schema::dropIfExists('project_movements');
    }
};
