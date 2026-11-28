<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Documentações (ADR-0006): tabela única; tender_id nulo = documento geral (M1).
 * tender_id nasce sem FK; a FK para tenders entra no M2.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->unsignedBigInteger('tender_id')->nullable();
            $table->string('type', 20);
            $table->string('name', 190);
            $table->string('path', 255);
            $table->string('original_name', 190);
            $table->unsignedInteger('size');
            $table->date('valid_until')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'tender_id', 'valid_until']);
            $table->index(['company_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('documents');
    }
};
