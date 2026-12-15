<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_milestones', fn (Blueprint $table) => $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete());
        Schema::table('project_requests', fn (Blueprint $table) => $table->foreignId('trial_manager_assigned_by')->nullable()->constrained('users')->restrictOnDelete());
        Schema::table('projects', fn (Blueprint $table) => $table->foreignId('demo_manager_id')->nullable()->constrained('users')->restrictOnDelete());
    }

    public function down(): void
    {
        Schema::table('project_milestones', fn (Blueprint $table) => $table->dropConstrainedForeignId('assignee_id'));
        Schema::table('projects', fn (Blueprint $table) => $table->dropConstrainedForeignId('demo_manager_id'));
        Schema::table('project_requests', fn (Blueprint $table) => $table->dropConstrainedForeignId('trial_manager_assigned_by'));
    }
};
