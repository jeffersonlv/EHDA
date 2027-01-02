<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Onde a migration dos favoritos parou no nome longo do índice, a tabela ficou sem a trava contra usuário repetido.
 * Instalações novas já a criam na migration original; aqui nada muda para elas.
 */
return new class extends Migration
{
    private const COLUMNS = ['public_notice_favorite_id', 'user_id'];

    public function up(): void
    {
        if (Schema::hasIndex('public_notice_favorite_users', self::COLUMNS, 'unique')) {
            return;
        }

        Schema::table('public_notice_favorite_users', function (Blueprint $table) {
            $table->unique(self::COLUMNS, 'pn_favorite_users_favorite_user_unique');
        });
    }

    /** A trava pertence à tabela e sai com ela, no down da migration original. */
    public function down(): void {}
};
