<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * P2 (UX): exclusão com desfazer. Produtos, fornecedores, órgãos, documentos gerais e cotações
 * ficam na "lixeira" por 60 s (ver TrashService); depois o comando ehda:purge-trash apaga de vez.
 */
return new class extends Migration
{
    private const TABLES = ['products', 'suppliers', 'public_bodies', 'documents', 'quotes'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->softDeletes();
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropSoftDeletes();
            });
        }
    }
};
