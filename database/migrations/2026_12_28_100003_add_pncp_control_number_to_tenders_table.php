<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Vínculo do edital com a licitação do PNCP (ADR-0023, D11): só o número de controle, sem FK entre bancos.
 * Único por empresa: a mesma licitação não é importada duas vezes para a mesma empresa.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenders', function (Blueprint $table) {
            $table->string('pncp_control_number', 60)->nullable()->after('clarification');
            $table->unique(['company_id', 'pncp_control_number']);
        });
    }

    public function down(): void
    {
        Schema::table('tenders', function (Blueprint $table) {
            $table->dropUnique(['company_id', 'pncp_control_number']);
            $table->dropColumn('pncp_control_number');
        });
    }
};
