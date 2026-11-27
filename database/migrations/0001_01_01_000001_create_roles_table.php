<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Perfis da empresa e permissões por módulo (ADR-0012).
 *
 * role_permissions não tem company_id: é filha de roles e só é lida pelo perfil
 * (que já é isolado por empresa). Existir a linha = o perfil tem a ação.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('description', 190)->nullable();
            // Perfil Admin do sistema: acesso total, não editável nem excluível.
            $table->boolean('is_system_admin')->default(false);
            // Perfis padrão: chave estável (admin, manager, operator), independente do nome,
            // que a empresa pode trocar (QA-04). Nulo nos perfis criados pela empresa.
            $table->string('system_key', 20)->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'name']);
            $table->unique(['company_id', 'system_key']);
            $table->index(['company_id', 'is_system_admin']);
        });

        Schema::create('role_permissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->string('module', 40);
            $table->string('action', 20);

            $table->unique(['role_id', 'module', 'action']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('role_permissions');
        Schema::dropIfExists('roles');
    }
};
