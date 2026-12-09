<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mcp_tokens', function (Blueprint $table) {
            // Token emitido por OAuth (A07): cliente de origem, recurso (aud) e refresh token guardado só como hash.
            $table->foreignId('oauth_client_id')->nullable()->constrained('oauth_clients')->nullOnDelete();
            $table->string('audience', 255)->nullable();
            $table->char('refresh_token_hash', 64)->nullable()->unique();
            $table->dateTime('refresh_expires_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('mcp_tokens', function (Blueprint $table) {
            $table->dropConstrainedForeignId('oauth_client_id');
            $table->dropColumn(['audience', 'refresh_token_hash', 'refresh_expires_at']);
        });
    }
};
