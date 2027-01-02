<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cor de identificação do cartão (independente da prioridade) e arquivamento (ADR-0030).
     */
    public function up(): void
    {
        Schema::table('kanban_cards', function (Blueprint $table) {
            $table->string('color', 20)->nullable()->after('priority');
            $table->timestamp('archived_at')->nullable()->after('done_at');
            $table->index(['kanban_board_id', 'archived_at']);
        });
    }

    public function down(): void
    {
        Schema::table('kanban_cards', function (Blueprint $table) {
            $table->dropIndex(['kanban_board_id', 'archived_at']);
            $table->dropColumn(['color', 'archived_at']);
        });
    }
};
