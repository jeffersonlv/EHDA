<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Esfera e poder do órgão, vindos do PNCP (esferaId, poderId), para preencher o órgão na importação (ADR-0023).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('pncp')->table('public_notices', function (Blueprint $table) {
            $table->string('org_sphere', 20)->nullable()->after('org_name');
            $table->string('org_power', 20)->nullable()->after('org_sphere');
        });
    }

    public function down(): void
    {
        Schema::connection('pncp')->table('public_notices', function (Blueprint $table) {
            $table->dropColumn(['org_sphere', 'org_power']);
        });
    }
};
