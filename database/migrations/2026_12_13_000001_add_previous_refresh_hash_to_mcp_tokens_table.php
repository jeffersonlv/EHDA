<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mcp_tokens', function (Blueprint $table) {
            // Hash do refresh token imediatamente anterior à última rotação: permite detectar reuso (A07).
            $table->char('previous_refresh_token_hash', 64)->nullable()->after('refresh_token_hash');
            $table->index('previous_refresh_token_hash');
        });
    }

    public function down(): void
    {
        Schema::table('mcp_tokens', function (Blueprint $table) {
            $table->dropIndex(['previous_refresh_token_hash']);
            $table->dropColumn('previous_refresh_token_hash');
        });
    }
};
