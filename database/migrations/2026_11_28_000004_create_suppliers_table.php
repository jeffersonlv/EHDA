<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fornecedores (M1). CNPJ sem máscara, maiúsculo, único por empresa.
 * active: resposta P5 do diretor — fornecedor com histórico não é excluído, mas pode ser desativado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('legal_name', 190);
            $table->char('cnpj', 14);
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->unique(['company_id', 'cnpj']);
            $table->index(['company_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('suppliers');
    }
};
