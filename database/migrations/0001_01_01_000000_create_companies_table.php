<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('name', 120);
            $table->string('legal_name', 190);
            // 14 caracteres sem máscara, maiúsculos (aceita o CNPJ alfanumérico, P8).
            $table->char('cnpj', 14)->unique();
            // active | suspended (P4).
            $table->string('status', 20)->default('active');
            // Só "timezone" no M0; demais chaves chegam com seus módulos.
            $table->json('settings')->nullable();
            $table->timestamps();

            $table->index('name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('companies');
    }
};
