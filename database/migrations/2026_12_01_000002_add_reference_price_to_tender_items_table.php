<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Valor de referência unitário do item do edital (M4, P5): usado como preço de referência na calculadora.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tender_items', function (Blueprint $table) {
            $table->decimal('reference_price', 14, 2)->nullable()->after('quantity');
        });
    }

    public function down(): void
    {
        Schema::table('tender_items', function (Blueprint $table) {
            $table->dropColumn('reference_price');
        });
    }
};
