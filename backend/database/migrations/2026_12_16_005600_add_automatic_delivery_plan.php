<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['project_requests', 'projects'] as $name) {
            Schema::table($name, function (Blueprint $table) use ($name) {
                $table->foreignId('delivery_manager_id')->nullable()->constrained('users')->restrictOnDelete();
                if ($name === 'project_requests') {
                    $table->json('delivery_tasks')->nullable();
                    $table->foreignId('delivery_manager_assigned_by')->nullable()->constrained('users')->nullOnDelete();
                }
            });
        }
    }

    public function down(): void
    {
        foreach (['project_requests', 'projects'] as $name) {
            Schema::table($name, function (Blueprint $table) use ($name) {
                $table->dropConstrainedForeignId('delivery_manager_id');
                if ($name === 'project_requests') {
                    $table->dropColumn('delivery_tasks');
                    $table->dropConstrainedForeignId('delivery_manager_assigned_by');
                }
            });
        }
    }
};
