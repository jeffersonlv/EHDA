<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Licitações do PNCP favoritadas pela empresa. Mora no banco principal; a licitação fica no banco "pncp"
 * (ADR-0023, D11), então guarda o uuid público, sem chave estrangeira.
 * Visível para a empresa toda, ou só para os usuários listados em public_notice_favorite_users.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Idempotente: um deploy que caiu no meio pode já ter criado a tabela sem registrar a migration.
        if (! Schema::hasTable('public_notice_favorites')) {
            Schema::create('public_notice_favorites', function (Blueprint $table) {
                $table->id();
                $table->uuid('uuid')->unique();
                $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->uuid('public_notice_uuid');
                $table->timestamps();
                $table->unique(['company_id', 'public_notice_uuid']);
            });
        }

        if (! Schema::hasTable('public_notice_favorite_users')) {
            Schema::create('public_notice_favorite_users', function (Blueprint $table) {
                $table->id();
                $table->foreignId('public_notice_favorite_id')->constrained('public_notice_favorites')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                // Nome curto: o automático passa de 64 caracteres, o limite do MySQL.
                $table->unique(['public_notice_favorite_id', 'user_id'], 'pn_favorite_users_favorite_user_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('public_notice_favorite_users');
        Schema::dropIfExists('public_notice_favorites');
    }
};
