<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_requests', function (Blueprint $table) {
            $table->char('instant_key', 36)->nullable()->unique();
            $table->string('instant_payment', 16)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('project_requests', function (Blueprint $table) {
            $table->dropUnique(['instant_key']);
            $table->dropColumn(['instant_key', 'instant_payment']);
        });
    }
};
