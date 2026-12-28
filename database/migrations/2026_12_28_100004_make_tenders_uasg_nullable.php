<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * UASG passa a ser opcional no edital (prompt A08): a licitação do PNCP nem sempre informa uma.
 * Reversível, mas o down() falha se houver editais sem UASG: nada é apagado nem alterado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenders', function (Blueprint $table) {
            $table->char('uasg', 6)->nullable()->change();
        });
    }

    public function down(): void
    {
        if (DB::table('tenders')->whereNull('uasg')->exists()) {
            throw new RuntimeException('Há editais sem UASG: a coluna não volta a ser obrigatória. Preencha a UASG desses editais e rode a migration de novo.');
        }

        Schema::table('tenders', function (Blueprint $table) {
            $table->char('uasg', 6)->nullable(false)->change();
        });
    }
};
