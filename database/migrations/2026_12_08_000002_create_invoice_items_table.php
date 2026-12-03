<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Itens da nota fiscal (A03a): um por item do empenho. `amount` é o valor do item no registro (R2, gravado pelo
 * servidor); `tax_pct` é o tributo real (nulo = a informar) e só é lido por quem vê "Margens" (R9).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_items', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->foreignId('commitment_note_item_id')->constrained('commitment_note_items')->restrictOnDelete();
            $table->decimal('amount', 14, 2);
            $table->decimal('tax_pct', 5, 2)->nullable();
            $table->timestamps();
            $table->unique(['invoice_id', 'commitment_note_item_id']);
            $table->index(['commitment_note_item_id']);
            $table->index(['company_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_items');
    }
};
