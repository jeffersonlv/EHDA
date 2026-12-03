<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A01 (itens 1 e 2): a UASG deixa o órgão e passa a ser do edital; "unidade compradora" some.
 * Ordem importa: a coluna nova nasce nula, recebe a UASG do órgão de cada edital e só então
 * a coluna sai de public_bodies (nada se perde). O índice (company_id, name) já existe desde o M1.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenders', function (Blueprint $table) {
            $table->char('uasg', 6)->nullable()->after('number');
        });

        DB::table('tenders')->update([
            'uasg' => DB::raw('(select public_bodies.uasg from public_bodies where public_bodies.id = tenders.public_body_id)'),
        ]);

        Schema::table('tenders', function (Blueprint $table) {
            $table->char('uasg', 6)->nullable(false)->change();
            $table->index(['company_id', 'uasg']);
        });

        Schema::table('public_bodies', function (Blueprint $table) {
            $this->dropUasgIndex($table);
        });

        Schema::table('public_bodies', function (Blueprint $table) {
            $table->dropColumn(['buying_unit', 'uasg']);
        });
    }

    /**
     * Reverte: devolve as colunas ao órgão (UASG = a do edital mais antigo do órgão; órgão sem
     * edital recebe 000000) e, como a UASG pode se repetir entre órgãos, o índice volta simples.
     */
    public function down(): void
    {
        Schema::table('public_bodies', function (Blueprint $table) {
            $table->string('buying_unit', 190)->default('');
            $table->char('uasg', 6)->default('000000');
        });

        DB::table('public_bodies')->update([
            'uasg' => DB::raw("coalesce((select tenders.uasg from tenders where tenders.public_body_id = public_bodies.id order by tenders.id limit 1), '000000')"),
        ]);

        Schema::table('public_bodies', function (Blueprint $table) {
            $table->index(['company_id', 'uasg']);
        });

        Schema::table('tenders', function (Blueprint $table) {
            $table->dropIndex(['company_id', 'uasg']);
        });

        Schema::table('tenders', function (Blueprint $table) {
            $table->dropColumn('uasg');
        });
    }

    private function dropUasgIndex(Blueprint $table): void
    {
        foreach (Schema::getIndexes('public_bodies') as $index) {
            if ($index['columns'] === ['company_id', 'uasg']) {
                $table->dropIndex($index['name']);
            }
        }
    }
};
