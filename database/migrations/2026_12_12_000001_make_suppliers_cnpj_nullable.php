<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CNPJ do fornecedor deixa de ser obrigatório. Continua único por empresa quando preenchido
 * (MySQL e SQLite aceitam várias linhas com NULL em índice único).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->char('cnpj', 14)->nullable()->change();
        });
    }

    /**
     * Só volta se nenhum fornecedor estiver sem CNPJ; o banco recusa o NOT NULL com linhas NULL.
     */
    public function down(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->char('cnpj', 14)->nullable(false)->change();
        });
    }
};
