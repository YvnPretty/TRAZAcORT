<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table): void {
            $table->foreignId('manager_id')->nullable()->constrained('users')->nullOnDelete();
        });
        Schema::create('project_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('quoted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('project_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->string('title', 160);
            $table->text('description');
            $table->date('desired_delivery')->nullable();
            $table->unsignedBigInteger('budget_cents')->nullable();
            $table->string('status', 16)->default('pending');
            $table->unsignedInteger('quote_version')->default(0);
            $table->text('scope')->nullable();
            $table->unsignedBigInteger('quote_cents')->nullable();
            $table->unsignedBigInteger('advance_cents')->nullable();
            $table->text('payment_terms')->nullable();
            $table->text('revision_notes')->nullable();
            $table->timestamps();
            $table->index(['customer_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_requests');
        Schema::table('projects', fn (Blueprint $table) => $table->dropConstrainedForeignId('manager_id'));
    }
};
