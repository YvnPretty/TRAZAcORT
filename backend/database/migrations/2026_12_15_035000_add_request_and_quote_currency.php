<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_requests', function (Blueprint $table) {
            $table->char('payment_currency', 3)->default('MXN');
        });
        Schema::table('project_quotes', function (Blueprint $table) {
            $table->char('currency', 3)->default('MXN');
            $table->unsignedInteger('rate_units')->default(1000000);
            // Existing MXN quotes already hold the MXN amount in amount_cents.
            $table->unsignedBigInteger('mxn_cents')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('project_quotes', fn (Blueprint $table) => $table->dropColumn(['currency', 'rate_units', 'mxn_cents']));
        Schema::table('project_requests', fn (Blueprint $table) => $table->dropColumn('payment_currency'));
    }
};
