<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('project_requests', function (Blueprint $table) {
            $table->char('automatic_key', 36)->nullable()->unique();
        });
        Schema::table('project_quotes', function (Blueprint $table) {
            $table->json('work_catalog')->nullable();
            $table->date('rate_on')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('project_quotes', fn (Blueprint $table) => $table->dropColumn(['work_catalog', 'rate_on']));
        Schema::table('project_requests', function (Blueprint $table) {
            $table->dropUnique(['automatic_key']);
            $table->dropColumn('automatic_key');
        });
    }
};
