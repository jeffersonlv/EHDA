<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('oauth_auth_codes', function (Blueprint $table) {
            $table->id();
            // SHA-256 do código: o código em claro só existe na URL de retorno, uma vez (A07).
            $table->char('code_hash', 64)->unique();
            $table->foreignId('oauth_client_id')->constrained('oauth_clients')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('redirect_uri', 500);
            $table->string('code_challenge', 128);
            $table->string('resource', 255);
            $table->string('ability', 8);
            $table->dateTime('expires_at');
            $table->dateTime('used_at')->nullable();
            // Token emitido por este código: se o código for reusado, esse token é revogado.
            $table->unsignedBigInteger('issued_token_id')->nullable();
            $table->timestamps();

            $table->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('oauth_auth_codes');
    }
};
