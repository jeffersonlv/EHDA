<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            // Nulo somente para o administrador da plataforma. restrictOnDelete: empresa
            // com usuários não é apagada por acidente (D3).
            $table->foreignId('company_id')->nullable()->constrained('companies')->restrictOnDelete();
            // Perfil da empresa (ADR-0012); nulo somente para o administrador da plataforma.
            $table->foreignId('role_id')->nullable()->constrained('roles')->restrictOnDelete();
            $table->boolean('is_platform_admin')->default(false);
            $table->string('name', 120);
            $table->string('email', 190)->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->boolean('active')->default(true);
            $table->timestamp('last_login_at')->nullable();
            $table->rememberToken();
            // Emissão do token de "Manter conectado": o servidor recusa token com mais de 30 dias (SEC-02).
            $table->timestamp('remember_issued_at')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'active']);
            $table->index('role_id');
        });

        Schema::create('user_permission_overrides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('module', 40);
            $table->string('action', 20);
            // allow | deny ("herdar do perfil" = sem linha).
            $table->string('effect', 10);
            $table->timestamps();

            $table->unique(['user_id', 'module', 'action']);
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('user_permission_overrides');
        Schema::dropIfExists('users');
    }
};
