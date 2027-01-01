<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Informação complementar da licitação, lida do PNCP (campo "informacaoComplementar"). Banco "pncp".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('pncp')->table('public_notices', function (Blueprint $table) {
            $table->text('additional_information')->nullable()->after('object');
        });
    }

    public function down(): void
    {
        Schema::connection('pncp')->table('public_notices', function (Blueprint $table) {
            $table->dropColumn('additional_information');
        });
    }
};
