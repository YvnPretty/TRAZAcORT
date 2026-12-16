<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('request_compensation_plans', function (Blueprint $table) {
            $table->foreignId('request_id')->constrained('project_requests')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('hours_hundredths');
            $table->unsignedInteger('hourly_cents');
            $table->unsignedBigInteger('amount_cents');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->primary(['request_id', 'user_id']);
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('request_compensation_plans');
    }
};
