<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Documentos gerais anexados a editais (ADR-0006, D5). Sem model. company_id gravado pelo
 * TenderDocumentService (SPEC 4); mesma empresa nos dois lados e documento geral
 * (tender_id nulo) garantidos na escrita. document_id restrictOnDelete: rede de segurança
 * do bloqueio "Anexado a N editais".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_tender', function (Blueprint $table) {
            $table->foreignId('document_id')->constrained('documents')->restrictOnDelete();
            $table->foreignId('tender_id')->constrained('tenders')->cascadeOnDelete();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->timestamps();

            $table->primary(['document_id', 'tender_id']);
            $table->index('tender_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_tender');
    }
};
