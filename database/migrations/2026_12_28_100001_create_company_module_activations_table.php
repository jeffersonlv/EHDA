<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Ativação genérica de módulos adicionais por empresa (ADR-0024). Substitui a tabela específica do PNCP,
 * copiando as linhas existentes. Desativado por padrão; chave do módulo vem de config/addons.php.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_module_activations', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('module', 64);
            $table->boolean('active')->default(false);
            $table->timestamp('changed_at')->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['company_id', 'module']);
        });

        if (Schema::hasTable('company_public_notice_activations')) {
            DB::table('company_public_notice_activations')->orderBy('id')->each(function ($row) {
                DB::table('company_module_activations')->insert([
                    'uuid' => (string) Str::uuid(),
                    'company_id' => $row->company_id,
                    'module' => 'public_notices',
                    'active' => $row->active,
                    'changed_at' => $row->changed_at,
                    'changed_by' => $row->changed_by,
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at,
                ]);
            });

            Schema::drop('company_public_notice_activations');
        }
    }

    public function down(): void
    {
        Schema::create('company_public_notice_activations', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('company_id')->unique()->constrained()->cascadeOnDelete();
            $table->boolean('active')->default(false);
            $table->timestamp('changed_at')->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        DB::table('company_module_activations')->where('module', 'public_notices')->orderBy('id')->each(function ($row) {
            DB::table('company_public_notice_activations')->insert([
                'uuid' => (string) Str::uuid(),
                'company_id' => $row->company_id,
                'active' => $row->active,
                'changed_at' => $row->changed_at,
                'changed_by' => $row->changed_by,
                'created_at' => $row->created_at,
                'updated_at' => $row->updated_at,
            ]);
        });

        Schema::dropIfExists('company_module_activations');
    }
};
