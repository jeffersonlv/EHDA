<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Simulações da calculadora de precificação (M4, ADR-0007): o servidor recalcula e grava os resultados.
 * Origens com restrictOnDelete: simulação salva bloqueia a exclusão do orçamento, produto e item (P7).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_simulations', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('title', 120)->nullable();
            $table->foreignId('product_id')->nullable()->constrained('products')->restrictOnDelete();
            $table->foreignId('quote_id')->nullable()->constrained('quotes')->restrictOnDelete();
            $table->foreignId('tender_item_id')->nullable()->constrained('tender_items')->restrictOnDelete();
            $table->decimal('cost', 14, 2);
            $table->decimal('freight', 14, 2);
            $table->decimal('tax_pct', 5, 2);
            $table->decimal('margin_pct', 5, 2);
            $table->decimal('reference_price', 14, 2)->nullable();
            $table->decimal('quantity', 14, 3)->default(1);
            $table->decimal('final_price', 14, 2);
            $table->decimal('net_margin', 14, 2)->nullable();
            $table->boolean('worth_it')->nullable();
            $table->unsignedTinyInteger('calculation_version')->default(1);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['company_id', 'created_at']);
            $table->index(['company_id', 'worth_it']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('price_simulations');
    }
};
