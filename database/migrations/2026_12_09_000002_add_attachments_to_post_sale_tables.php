<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Anexos do pós-venda (A03b, P13): um arquivo por registro. PDF da nota de empenho; PDF ou XML da nota fiscal.
 * Só o DocumentStorage grava; o caminho é interno (companies/{uuid}/commitments|invoices/{uuid}.pdf|xml) e nunca sai do servidor.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['commitment_notes', 'invoices'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->string('attachment_path')->nullable();
                $table->string('attachment_original_name', 190)->nullable();
                $table->unsignedBigInteger('attachment_size')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['commitment_notes', 'invoices'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropColumn(['attachment_path', 'attachment_original_name', 'attachment_size']);
            });
        }
    }
};
