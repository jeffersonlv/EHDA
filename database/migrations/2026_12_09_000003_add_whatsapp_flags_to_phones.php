<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Link para WhatsApp (A05): telefone de contato do fornecedor já existe; usuário e empresa ganham telefone opcional.
 * phone_is_whatsapp é marcado pelo usuário (o sistema não detecta WhatsApp) e começa desmarcado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supplier_contacts', function (Blueprint $table) {
            $table->boolean('phone_is_whatsapp')->default(false)->after('phone');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('phone', 20)->nullable()->after('email');
            $table->boolean('phone_is_whatsapp')->default(false)->after('phone');
        });

        Schema::table('companies', function (Blueprint $table) {
            $table->string('phone', 20)->nullable()->after('cnpj');
            $table->boolean('phone_is_whatsapp')->default(false)->after('phone');
        });
    }

    public function down(): void
    {
        Schema::table('supplier_contacts', function (Blueprint $table) {
            $table->dropColumn('phone_is_whatsapp');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['phone', 'phone_is_whatsapp']);
        });

        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn(['phone', 'phone_is_whatsapp']);
        });
    }
};
