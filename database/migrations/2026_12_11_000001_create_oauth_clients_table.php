<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Clientes de IA registrados por DCR (RFC 7591) no servidor MCP (A07). Clientes públicos: sem segredo.
        Schema::create('oauth_clients', function (Blueprint $table) {
            $table->id();
            $table->uuid('client_id')->unique();
            $table->string('name', 80);
            $table->json('redirect_uris');
            $table->string('created_ip', 45)->nullable();
            $table->dateTime('last_used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('oauth_clients');
    }
};
