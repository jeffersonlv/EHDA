<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Catálogo do fornecedor: cada item é um arquivo (no disco privado da empresa, nome UUID) ou um link externo.
 * Só informativo: guarda a data de inserção; sem validade configurável.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_catalog_items', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained('suppliers')->cascadeOnDelete();
            $table->string('kind', 10);
            $table->string('name', 190)->nullable();
            $table->string('description', 500)->nullable();
            $table->string('url', 2048)->nullable();
            $table->string('path', 255)->nullable();
            $table->string('original_name', 190)->nullable();
            $table->unsignedInteger('size')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'supplier_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_catalog_items');
    }
};
