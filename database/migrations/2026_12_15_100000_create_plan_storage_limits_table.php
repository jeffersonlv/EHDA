<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cota de armazenamento por plano, definida pelo administrador da plataforma (sobrepõe config/plans.php).
     */
    public function up(): void
    {
        Schema::create('plan_storage_limits', function (Blueprint $table) {
            $table->id();
            $table->string('plan', 20)->unique();
            $table->unsignedInteger('storage_mb');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_storage_limits');
    }
};
