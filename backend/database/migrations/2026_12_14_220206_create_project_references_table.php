<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_references', function (Blueprint $table) {
            $table->id();
            $table->foreignId('request_id')->nullable()->index()->constrained('project_requests')->cascadeOnDelete();
            $table->foreignId('project_id')->nullable()->index()->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained();
            $table->foreignId('author_id')->constrained('users');
            $table->string('name');
            $table->string('kind', 12);
            $table->unsignedInteger('bytes');
            $table->longText('payload')->nullable();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_references');
    }
};
