<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Controle da coleta do PNCP (ADR-0023): execuções, pontos de retomada e trava.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('pncp')->create('pncp_sync_runs', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 40);
            $table->dateTime('started_at');
            $table->dateTime('finished_at')->nullable();
            $table->unsignedInteger('calls')->default(0);
            $table->unsignedInteger('stored')->default(0);
            $table->unsignedInteger('changed')->default(0);
            $table->unsignedInteger('errors')->default(0);
            $table->unsignedInteger('rate_limited')->default(0);
            $table->string('status', 20)->default('running');
            $table->string('message', 500)->nullable();
            $table->timestamps();

            $table->index('started_at');
        });

        // Um registro por ponto de retomada: tipo de consulta, modalidade, período e página, além do backoff.
        Schema::connection('pncp')->create('pncp_sync_cursors', function (Blueprint $table) {
            $table->id();
            $table->string('key', 120)->unique();
            $table->unsignedSmallInteger('modality_code')->nullable();
            $table->date('period_from')->nullable();
            $table->date('period_to')->nullable();
            $table->unsignedInteger('page')->default(1);
            $table->dateTime('last_success_at')->nullable();
            $table->unsignedTinyInteger('backoff_step')->default(0);
            $table->dateTime('retry_at')->nullable();
            $table->string('last_error', 255)->nullable();
            $table->timestamps();
        });

        Schema::connection('pncp')->create('pncp_sync_locks', function (Blueprint $table) {
            $table->string('name', 40)->primary();
            $table->string('token', 64);
            $table->dateTime('expires_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection('pncp')->dropIfExists('pncp_sync_locks');
        Schema::connection('pncp')->dropIfExists('pncp_sync_cursors');
        Schema::connection('pncp')->dropIfExists('pncp_sync_runs');
    }
};
