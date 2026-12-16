<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('gateway_payments', function (Blueprint $t) {
            $t->unsignedTinyInteger('installment')->nullable();
            $t->timestamp('consented_at')->nullable();
            $t->string('schedule_id', 191)->nullable();
            $t->string('stripe_customer', 191)->nullable();
            $t->string('invoice_id', 191)->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('gateway_payments', function (Blueprint $t) {
            $t->dropUnique(['invoice_id']);
            $t->dropColumn(['installment', 'consented_at', 'schedule_id', 'stripe_customer', 'invoice_id']);
        });
    }
};
