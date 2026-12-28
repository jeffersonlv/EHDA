<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ativação do módulo "Licitações abertas" por empresa (ADR-0023, D1/D2). Nasce desativado.
 * Mora no banco principal: a base do PNCP fica no banco "pncp" (D11).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_public_notice_activations', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('company_id')->unique()->constrained()->cascadeOnDelete();
            $table->boolean('active')->default(false);
            $table->timestamp('changed_at')->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_public_notice_activations');
    }
};
