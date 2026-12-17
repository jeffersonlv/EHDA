<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Órgão público: dados complementares opcionais (todos nulos por padrão; nada bloqueia o cadastro).
 * O índice (company_id, cnpj) só acelera o aviso de CNPJ já cadastrado; não é único.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('public_bodies', function (Blueprint $table) {
            $table->string('cnpj', 20)->nullable()->after('name');
            $table->string('sphere', 20)->nullable();
            $table->string('power', 20)->nullable();
            $table->char('state', 2)->nullable();
            $table->string('city', 120)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email', 190)->nullable();
            $table->string('responsible_name', 120)->nullable();
            $table->string('responsible_contact', 120)->nullable();
            $table->string('purchase_portal', 255)->nullable();
            $table->text('notes')->nullable();

            $table->index(['company_id', 'cnpj']);
            $table->index(['company_id', 'sphere']);
            $table->index(['company_id', 'state']);
        });
    }

    public function down(): void
    {
        Schema::table('public_bodies', function (Blueprint $table) {
            $table->dropIndex(['company_id', 'cnpj']);
            $table->dropIndex(['company_id', 'sphere']);
            $table->dropIndex(['company_id', 'state']);
            $table->dropColumn([
                'cnpj', 'sphere', 'power', 'state', 'city', 'address', 'phone', 'email',
                'responsible_name', 'responsible_contact', 'purchase_portal', 'notes',
            ]);
        });
    }
};
