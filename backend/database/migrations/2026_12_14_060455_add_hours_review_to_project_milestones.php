<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('project_milestones', function (Blueprint $table) {
            $table->unsignedInteger('revision')->default(0);
            $table->string('hours_decision', 12)->nullable();
            $table->string('review_reason', 500)->nullable();
            $table->string('reviewer')->nullable();
            $table->timestamp('reviewed_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('project_milestones', function (Blueprint $table) {
            $table->dropColumn(['revision', 'hours_decision', 'review_reason', 'reviewer', 'reviewed_at']);
        });
    }
};
