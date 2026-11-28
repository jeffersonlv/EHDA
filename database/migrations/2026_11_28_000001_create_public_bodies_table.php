<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Órgãos públicos (M1): uma linha por UASG, única por empresa (ADR-0013).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('public_bodies', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('name', 190);
            $table->string('buying_unit', 190);
            $table->char('uasg', 6);
            $table->timestamps();

            $table->unique(['company_id', 'uasg']);
            $table->index(['company_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('public_bodies');
    }
};
