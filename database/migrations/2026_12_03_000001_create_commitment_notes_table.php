<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Notas de empenho (M5a, ADR-0010). `amount` é a soma dos itens, gravada pelo servidor (R3).
 * tender_id com restrictOnDelete: empenho bloqueia a exclusão do edital (rede de segurança do DeletionGuard).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commitment_notes', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('tender_id')->constrained('tenders')->restrictOnDelete();
            $table->string('number', 40);
            $table->date('issued_at');
            $table->decimal('amount', 14, 2);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['tender_id', 'number']);
            $table->index(['company_id', 'issued_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commitment_notes');
    }
};
