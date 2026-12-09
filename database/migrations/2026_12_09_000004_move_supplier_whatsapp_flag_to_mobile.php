<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A caixa "Este número é WhatsApp" passa do telefone para o celular do contato (pedido do Jef, 09/12):
 * o botão de WhatsApp fica no campo "Celular / WhatsApp" e a lista abre o celular.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supplier_contacts', function (Blueprint $table) {
            $table->boolean('mobile_is_whatsapp')->default(false)->after('mobile');
        });

        Schema::table('supplier_contacts', function (Blueprint $table) {
            $table->dropColumn('phone_is_whatsapp');
        });
    }

    public function down(): void
    {
        Schema::table('supplier_contacts', function (Blueprint $table) {
            $table->boolean('phone_is_whatsapp')->default(false)->after('phone');
        });

        Schema::table('supplier_contacts', function (Blueprint $table) {
            $table->dropColumn('mobile_is_whatsapp');
        });
    }
};
