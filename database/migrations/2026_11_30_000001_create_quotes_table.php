<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Orçamentos (M3, ADR-0008): tabela única, solicitação e devolutiva na mesma linha.
 * product/supplier/contact/tender_item com restrictOnDelete: rede de segurança dos bloqueios de exclusão.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quotes', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
            $table->foreignId('contact_id')->constrained('supplier_contacts')->restrictOnDelete();
            $table->foreignId('tender_item_id')->nullable()->constrained('tender_items')->restrictOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('requested_at');
            $table->decimal('reference_quantity', 14, 3);
            $table->string('unit', 30);
            $table->decimal('target_price', 14, 2)->nullable();
            $table->unsignedSmallInteger('target_lead_time_days')->nullable();
            $table->decimal('target_freight', 14, 2)->nullable();
            $table->string('status', 20)->default('awaiting');
            $table->decimal('price', 14, 2)->nullable();
            $table->unsignedSmallInteger('lead_time_days')->nullable();
            $table->decimal('freight', 14, 2)->nullable();
            $table->decimal('tax_pct', 5, 2)->nullable();
            $table->date('answered_at')->nullable();
            $table->date('valid_until')->nullable();
            $table->unsignedSmallInteger('response_days')->nullable();
            $table->foreignId('answered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('datasheet_path', 255)->nullable();
            $table->string('datasheet_original_name', 190)->nullable();
            $table->unsignedInteger('datasheet_size')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'number']);
            $table->index(['company_id', 'status', 'requested_at']);
            $table->index(['company_id', 'product_id', 'status']);
            $table->index(['company_id', 'supplier_id', 'status']);
            $table->index('tender_item_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quotes');
    }
};
