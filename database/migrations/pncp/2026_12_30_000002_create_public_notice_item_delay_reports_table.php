<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Relatos de demora na busca de itens (botão "Reportar" após 20 s). Sem company_id: só tempo e licitação (ADR-0003, dados públicos).
 * Banco "pncp".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('pncp')->create('public_notice_item_delay_reports', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('public_notice_id');
            $table->unsignedInteger('elapsed_seconds');
            $table->dateTime('queued_at')->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->dateTime('reported_at');
            $table->index(['reported_at']);
            $table->index(['public_notice_id']);
        });
    }

    public function down(): void
    {
        Schema::connection('pncp')->dropIfExists('public_notice_item_delay_reports');
    }
};
