<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Quem cadastrou um link declarou ser responsável por ele (e, se for http, confirmou o risco). Guarda o momento.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supplier_catalog_items', function (Blueprint $table) {
            $table->timestamp('responsibility_accepted_at')->nullable()->after('url');
        });
    }

    public function down(): void
    {
        Schema::table('supplier_catalog_items', function (Blueprint $table) {
            $table->dropColumn('responsibility_accepted_at');
        });
    }
};
