<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('gateway_payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('request_id')->constrained('project_requests')->restrictOnDelete();
            $t->foreignId('quote_id')->constrained('project_quotes')->restrictOnDelete();
            $t->foreignId('project_movement_id')->nullable()->constrained('project_movements')->restrictOnDelete();
            $t->uuid('checkout_key')->unique();
            $t->string('mode', 8);
            $t->string('status', 20);
            $t->string('reconciliation_status', 24)->default('pending');
            $t->char('currency', 3);
            $t->unsignedBigInteger('amount_cents');
            $t->unsignedBigInteger('rate_units');
            $t->unsignedBigInteger('tax_cents')->default(0);
            $t->unsignedBigInteger('refund_total_cents')->default(0);
            $t->unsignedBigInteger('refunded_cents')->default(0);
            $t->boolean('disputed')->default(false);
            $t->boolean('automatic_tax')->default(false);
            $t->string('session_id', 191)->nullable()->unique();
            $t->string('charge_id', 191)->nullable()->unique();
            $t->string('balance_id', 191)->nullable()->unique();
            $t->char('settlement_currency', 3)->nullable();
            $t->bigInteger('gross_settlement_cents')->nullable();
            $t->bigInteger('fee_cents')->nullable();
            $t->bigInteger('net_cents')->nullable();
            $t->date('available_on')->nullable();
            $t->string('payout_id', 191)->nullable()->index();
            $t->string('payout_status', 20)->nullable();
            $t->date('payout_arrival_on')->nullable();
            $t->timestamp('confirmed_at')->nullable();
            $t->timestamps();
            $t->index(['request_id', 'mode', 'status']);
        });
        Schema::table('project_movements', fn (Blueprint $t) => $t->unsignedBigInteger('gateway_payment_id')->nullable()->index());
    }

    public function down(): void
    {
        Schema::table('project_movements', function (Blueprint $t) {
            $t->dropIndex(['gateway_payment_id']);
            $t->dropColumn('gateway_payment_id');
        });
        Schema::dropIfExists('gateway_payments');
    }
};
