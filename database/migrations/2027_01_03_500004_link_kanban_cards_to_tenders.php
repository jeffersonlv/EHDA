<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cartão do Kanban ligado a um edital (ADR-0030, emenda de 02/01/2027). Apagar o edital só solta o cartão.
     */
    public function up(): void
    {
        Schema::table('kanban_cards', function (Blueprint $table) {
            $table->foreignId('tender_id')->nullable()->after('kanban_column_id')->constrained('tenders')->nullOnDelete();
            $table->index(['company_id', 'tender_id']);
        });
    }

    public function down(): void
    {
        Schema::table('kanban_cards', function (Blueprint $table) {
            $table->dropIndex(['company_id', 'tender_id']);
            $table->dropConstrainedForeignId('tender_id');
        });
    }
};
