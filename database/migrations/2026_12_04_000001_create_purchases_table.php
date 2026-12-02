<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Compras de itens de empenho (M5b). Uma compra por item de empenho (P6); quantidade = a do item de empenho.
 * Margens e "produto comprado" não são gravados: calculados na leitura (R4–R8, D6). Visível/editável só com Margens (P7).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchases', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('commitment_note_item_id')->unique()->constrained('commitment_note_items')->restrictOnDelete();
            $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
            $table->foreignId('quote_id')->nullable()->constrained('quotes')->restrictOnDelete();
            $table->date('purchased_at');
            $table->decimal('unit_cost', 14, 2);
            $table->decimal('freight', 14, 2);
            $table->unsignedSmallInteger('delivery_days')->nullable();
            $table->date('delivery_due_at')->nullable();
            $table->decimal('estimated_tax_pct', 5, 2)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['company_id', 'purchased_at']);
            $table->index(['supplier_id']);
            $table->index(['quote_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchases');
    }
};
