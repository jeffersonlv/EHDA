<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dashboard modular por usuário (ADR-0031). Um dashboard por pessoa: cada linha é um widget do layout dela.
 *
 * dashboard_widgets: chave do catálogo (ex.: tenders_pending), posição, largura (4, 6 ou 12 colunas de 12) e
 * se está oculto. Único por usuário e widget.
 * dashboard_layout_versions: foto do layout antes de cada alteração, para desfazer (máximo de 20 por usuário,
 * aparado pela aplicação).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dashboard_widgets', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('widget', 60);
            $table->unsignedInteger('position')->default(0);
            $table->unsignedTinyInteger('width')->default(6);
            $table->boolean('hidden')->default(false);
            $table->timestamps();

            $table->unique(['user_id', 'widget']);
            $table->index(['company_id', 'user_id']);
        });

        Schema::create('dashboard_layout_versions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('reason', 60);
            $table->json('layout');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dashboard_layout_versions');
        Schema::dropIfExists('dashboard_widgets');
    }
};
