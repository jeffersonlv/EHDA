<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cartão do Kanban ligado a órgão, produto ou fornecedor (ADR-0030, emenda de 02/01/2027).
     */
    public function up(): void
    {
        Schema::table('kanban_cards', function (Blueprint $table) {
            $table->foreignId('public_body_id')->nullable()->after('tender_id')->constrained('public_bodies')->nullOnDelete();
            $table->foreignId('product_id')->nullable()->after('public_body_id')->constrained('products')->nullOnDelete();
            $table->foreignId('supplier_id')->nullable()->after('product_id')->constrained('suppliers')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('kanban_cards', function (Blueprint $table) {
            $table->dropConstrainedForeignId('supplier_id');
            $table->dropConstrainedForeignId('product_id');
            $table->dropConstrainedForeignId('public_body_id');
        });
    }
};
