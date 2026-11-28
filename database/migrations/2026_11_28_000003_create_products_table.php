<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Produtos e serviços (M1) com o termo de referência (descrição + especificação).
 * segment_id com restrictOnDelete: rede de segurança da exclusão segura (plano 2.9).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('segment_id')->constrained('segments')->restrictOnDelete();
            $table->string('name', 190);
            $table->string('type', 10);
            $table->string('unit', 30)->nullable();
            $table->text('description')->nullable();
            $table->text('specification')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'name']);
            $table->index(['company_id', 'segment_id', 'name']);
            $table->index(['company_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
