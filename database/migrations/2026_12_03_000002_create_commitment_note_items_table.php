<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Itens da nota de empenho (M5a): só itens vencidos do mesmo edital (regra no serviço).
 * O mesmo item pode estar em empenhos diferentes, somando no máximo a quantidade vencida (R13).
 * O total do item não é gravado (R2); tender_item_id com restrictOnDelete bloqueia a exclusão do item.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commitment_note_items', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('commitment_note_id')->constrained('commitment_notes')->cascadeOnDelete();
            $table->foreignId('tender_item_id')->constrained('tender_items')->restrictOnDelete();
            $table->decimal('quantity', 14, 3);
            $table->decimal('unit_price', 14, 2);
            $table->timestamps();
            $table->unique(['commitment_note_id', 'tender_item_id']);
            $table->index(['tender_item_id']);
            $table->index(['company_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commitment_note_items');
    }
};
