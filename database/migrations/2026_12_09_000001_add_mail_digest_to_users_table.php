<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Resumo diário por e-mail (A03b): preferência por usuário (ligado por padrão; digest_types nulo = todos os tipos que
 * o perfil enxerga) e a marca de idempotência (digest_sent_on = data LOCAL da empresa do último resumo reservado).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('digest_enabled')->default(true)->after('active');
            $table->json('digest_types')->nullable()->after('digest_enabled');
            $table->date('digest_sent_on')->nullable()->after('digest_types');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['digest_enabled', 'digest_types', 'digest_sent_on']);
        });
    }
};
