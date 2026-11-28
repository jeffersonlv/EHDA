<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Editais (M2, ADR-0004/0010/0013). session_at em UTC; status derivado dos itens e
 * gravado só pelo TenderStatusUpdater (status_pending ⇔ status = pending).
 * public_body_id restrictOnDelete: rede de segurança do bloqueio de exclusão de órgão.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenders', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('public_body_id')->constrained('public_bodies')->restrictOnDelete();
            $table->string('number', 40);
            $table->text('object')->nullable();
            $table->string('portal', 190)->nullable();
            $table->dateTime('session_at');
            $table->text('clarification')->nullable();
            $table->string('status', 20)->default('scheduled');
            $table->boolean('status_pending')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'public_body_id', 'number']);
            $table->index(['company_id', 'status', 'session_at']);
            $table->index(['company_id', 'session_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenders');
    }
};
