<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Base nacional do PNCP (ADR-0023). Banco "pncp", separado do principal (D11).
 * Dados públicos e globais: sem company_id (ADR-0003). Sem dados de pessoa física.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('pncp')->create('public_notices', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('pncp_control_number', 60)->unique();
            $table->char('org_cnpj', 14)->index();
            $table->string('org_name', 255);
            $table->string('unit_code', 20)->nullable();
            $table->string('unit_name', 255)->nullable();
            $table->char('uf', 2)->index();
            $table->string('municipality', 120)->nullable();
            $table->unsignedSmallInteger('modality_code');
            $table->string('modality_name', 120);
            $table->unsignedTinyInteger('dispute_mode_code')->nullable();
            $table->string('dispute_mode_name', 120)->nullable();
            $table->string('number', 30)->nullable();
            $table->unsignedSmallInteger('year');
            $table->unsignedBigInteger('sequence');
            $table->text('object');
            $table->decimal('estimated_value', 16, 2)->nullable();
            $table->boolean('budget_secret')->default(false);
            $table->dateTime('proposals_open_at')->nullable();
            $table->dateTime('proposals_close_at')->index();
            $table->string('situation', 60)->nullable();
            $table->boolean('is_valid')->default(true)->index();
            $table->string('source_system', 120)->nullable();
            $table->string('source_url', 2048)->nullable();
            $table->string('pncp_url', 2048)->nullable();
            $table->dateTime('pncp_updated_at')->nullable();
            $table->dateTime('items_collected_at')->nullable();
            $table->dateTime('items_for_update_at')->nullable();
            $table->dateTime('files_collected_at')->nullable();
            $table->dateTime('files_for_update_at')->nullable();
            $table->timestamps();

            $table->index(['is_valid', 'proposals_close_at']);
        });

        // FULLTEXT só existe no MySQL; nos testes (SQLite) a busca usa a alternativa de PublicNoticeSearch.
        if (Schema::connection('pncp')->getConnection()->getDriverName() === 'mysql') {
            Schema::connection('pncp')->table('public_notices', fn (Blueprint $table) => $table->fullText('object'));
            Schema::connection('pncp')->table('public_notice_items', fn (Blueprint $table) => $table->fullText('description'));
        }

        Schema::connection('pncp')->create('public_notice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('public_notice_id')->constrained('public_notices')->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->string('description', 2000);
            $table->decimal('quantity', 16, 3)->nullable();
            $table->string('unit', 60)->nullable();
            $table->decimal('estimated_unit_price', 16, 4)->nullable();
            $table->timestamps();

            $table->unique(['public_notice_id', 'number']);
        });

        Schema::connection('pncp')->create('public_notice_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('public_notice_id')->constrained('public_notices')->cascadeOnDelete();
            $table->string('title', 255);
            $table->string('kind', 120)->nullable();
            $table->string('url', 2048);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection('pncp')->dropIfExists('public_notice_files');
        Schema::connection('pncp')->dropIfExists('public_notice_items');
        Schema::connection('pncp')->dropIfExists('public_notices');
    }
};
