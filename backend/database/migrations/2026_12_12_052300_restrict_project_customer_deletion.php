<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', fn (Blueprint $table) => $table->dropForeign(['customer_id']));
        Schema::table('projects', fn (Blueprint $table) => $table->foreign('customer_id')->references('id')->on('customers')->restrictOnDelete());
    }

    public function down(): void
    {
        Schema::table('projects', fn (Blueprint $table) => $table->dropForeign(['customer_id']));
        Schema::table('projects', fn (Blueprint $table) => $table->foreign('customer_id')->references('id')->on('customers')->cascadeOnDelete());
    }
};
