<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FK prevista no M1 para documents.tender_id (documentos específicos de edital).
 * restrictOnDelete: o TenderService apaga os específicos e os arquivos antes do edital;
 * a FK só impede órfãos. down() remove só a FK (a coluna é do M1).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->foreign('tender_id')->references('id')->on('tenders')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->dropForeign(['tender_id']);
        });
    }
};
