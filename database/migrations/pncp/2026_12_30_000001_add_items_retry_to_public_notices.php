<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Espera por licitação na coleta de itens: uma licitação que falha sai da frente da fila e volta depois,
 * sem parar as demais (ADR-0023). Banco "pncp".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('pncp')->table('public_notices', function (Blueprint $table) {
            $table->unsignedInteger('items_attempts')->default(0)->after('items_for_update_at');
            $table->dateTime('items_retry_at')->nullable()->after('items_attempts');
        });
    }

    public function down(): void
    {
        Schema::connection('pncp')->table('public_notices', function (Blueprint $table) {
            $table->dropColumn(['items_attempts', 'items_retry_at']);
        });
    }
};
