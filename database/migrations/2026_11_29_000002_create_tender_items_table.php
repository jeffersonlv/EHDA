<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Itens do edital (ADR-0010). As colunas de resultado nascem no M2 com result = pending;
 * a tela que as preenche é do M5. product_id restrictOnDelete: rede de segurança do
 * bloqueio de exclusão de produto.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tender_items', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('tender_id')->constrained('tenders')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->unsignedSmallInteger('number');
            $table->string('unit', 30);
            $table->decimal('quantity', 14, 3);
            $table->string('result', 20)->default('pending');
            $table->unsignedSmallInteger('position')->nullable();
            $table->decimal('awarded_unit_price', 14, 2)->nullable();
            $table->decimal('awarded_total', 14, 2)->nullable();
            $table->timestamp('result_informed_at')->nullable();
            $table->foreignId('result_informed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tender_id', 'number']);
            $table->index(['tender_id', 'result']);
            $table->index(['company_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tender_items');
    }
};
