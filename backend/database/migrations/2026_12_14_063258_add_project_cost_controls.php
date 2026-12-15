<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $t) {
            $t->unsignedBigInteger('price_cents')->nullable();
            $t->unsignedBigInteger('budget_cents')->nullable();
            $t->unsignedInteger('finance_revision')->default(0);
        });
        Schema::table('project_members', function (Blueprint $t) {
            $t->unsignedInteger('hourly_cents')->nullable();
            $t->string('specialty', 80)->nullable();
        });
        Schema::table('project_milestones', fn (Blueprint $t) => $t->json('labor')->nullable());
        Schema::table('project_movements', function (Blueprint $t) {
            $t->unsignedBigInteger('labor_stage_id')->nullable()->index();
            $t->string('technology', 80)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('project_movements', function (Blueprint $t) {
            $t->dropIndex(['labor_stage_id']);
            $t->dropColumn(['labor_stage_id', 'technology']);
        });
        Schema::table('project_milestones', fn (Blueprint $t) => $t->dropColumn('labor'));
        Schema::table('project_members', fn (Blueprint $t) => $t->dropColumn(['hourly_cents', 'specialty']));
        Schema::table('projects', fn (Blueprint $t) => $t->dropColumn(['price_cents', 'budget_cents', 'finance_revision']));
    }
};
