<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A06: alerta de churn e atraso por e-mail é opção de cada admin da plataforma. Desligado por padrão.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('finance_alerts_mail')->default(false)->after('digest_sent_on');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('finance_alerts_mail');
        });
    }
};
