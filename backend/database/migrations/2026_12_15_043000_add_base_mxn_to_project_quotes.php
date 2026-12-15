<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_quotes', fn (Blueprint $table) => $table->unsignedBigInteger('base_mxn_cents')->nullable());
    }

    public function down(): void
    {
        Schema::table('project_quotes', fn (Blueprint $table) => $table->dropColumn('base_mxn_cents'));
    }
};
