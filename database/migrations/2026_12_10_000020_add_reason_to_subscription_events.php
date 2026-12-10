<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Encerramento pelo admin da plataforma: o motivo (obrigatório) fica no evento do histórico de planos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscription_events', function (Blueprint $table) {
            $table->string('reason', 255)->nullable()->after('source');
        });
    }

    public function down(): void
    {
        Schema::table('subscription_events', function (Blueprint $table) {
            $table->dropColumn('reason');
        });
    }
};
