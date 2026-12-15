<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained();
            $table->foreignId('client_id')->constrained('users');
            $table->string('title');
            $table->text('brief');
            $table->date('desired_on')->nullable();
            $table->string('status')->default('submitted');
            $table->unsignedInteger('revision')->default(0);
            $table->foreignId('manager_id')->nullable()->constrained('users');
            $table->foreignId('estimator_id')->nullable()->constrained('users');
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('assigned_by')->nullable()->constrained('users');
            $table->timestamp('assigned_at')->nullable();
            $table->json('team')->nullable();
            $table->foreignId('project_id')->nullable()->unique()->constrained();
            $table->timestamps();
        });

        Schema::create('project_quotes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('request_id')->constrained('project_requests');
            $table->unsignedInteger('version');
            $table->unique(['request_id', 'version']);
            $table->foreignId('author_id')->constrained('users');
            $table->text('scope');
            $table->unsignedBigInteger('amount_cents');
            $table->date('delivery_on');
            $table->string('status')->default('draft');
            $table->foreignId('published_by')->nullable()->constrained('users');
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->text('feedback')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_quotes');
        Schema::dropIfExists('project_requests');
    }
};
