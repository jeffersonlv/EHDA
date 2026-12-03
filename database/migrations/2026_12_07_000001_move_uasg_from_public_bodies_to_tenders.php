<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A01 (itens 1 e 2): a UASG deixa o órgão e passa a ser do edital; "unidade compradora" some.
 *
 * Passos protegidos (no MySQL o DDL não é transacional: depois de uma falha no meio, rodar de novo continua
 * de onde parou): 1) tenders.uasg nula; 2) nomes repetidos na mesma empresa ganham " (UASG xxxxxx)";
 * 3) copia a UASG do órgão para cada edital; 4) NOT NULL + índice do edital; 5) nome único por empresa;
 * 6) sai a unique (company_id, uasg) do órgão e depois as colunas. O índice novo entra antes de o antigo sair,
 * para a chave estrangeira de company_id nunca ficar sem índice.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('tenders', 'uasg')) {
            Schema::table('tenders', function (Blueprint $table) {
                $table->char('uasg', 6)->nullable()->after('number');
            });
        }

        if (Schema::hasColumn('public_bodies', 'uasg')) {
            $this->renameDuplicateNames();

            DB::table('tenders')->whereNull('uasg')->update([
                'uasg' => DB::raw('(select public_bodies.uasg from public_bodies where public_bodies.id = tenders.public_body_id)'),
            ]);
        }

        if (DB::table('tenders')->whereNull('uasg')->exists()) {
            throw new RuntimeException('Há editais sem UASG: a coluna do órgão não pôde ser copiada. Nada foi apagado; confira public_bodies.uasg e rode a migration de novo.');
        }

        Schema::table('tenders', function (Blueprint $table) {
            $table->char('uasg', 6)->nullable(false)->change();
        });

        if (! $this->hasIndex('tenders', ['company_id', 'uasg'])) {
            Schema::table('tenders', function (Blueprint $table) {
                $table->index(['company_id', 'uasg']);
            });
        }

        // REV10-04: nome único por empresa (o índice simples é trocado só depois de o único existir).
        if (! $this->hasIndex('public_bodies', ['company_id', 'name'], true)) {
            Schema::table('public_bodies', function (Blueprint $table) {
                $table->unique(['company_id', 'name']);
            });
        }

        $this->dropIndexes('public_bodies', fn (array $i) => $i['columns'] === ['company_id', 'uasg'] || ($i['columns'] === ['company_id', 'name'] && ! $i['unique']));

        foreach (['buying_unit', 'uasg'] as $column) {
            if (Schema::hasColumn('public_bodies', $column)) {
                Schema::table('public_bodies', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }

    /**
     * Reverte: devolve as colunas ao órgão (UASG = a do edital mais antigo do órgão; órgão sem edital recebe
     * 000000; "unidade compradora" não é guardada em lugar nenhum e volta vazia). Os índices voltam simples:
     * a unique de UASG não é restaurável. Os nomes renomeados no up() não voltam ao texto antigo.
     */
    public function down(): void
    {
        if (! Schema::hasColumn('public_bodies', 'buying_unit')) {
            Schema::table('public_bodies', fn (Blueprint $table) => $table->string('buying_unit', 190)->default(''));
        }

        if (! Schema::hasColumn('public_bodies', 'uasg')) {
            Schema::table('public_bodies', fn (Blueprint $table) => $table->char('uasg', 6)->default('000000'));
        }

        if (Schema::hasColumn('tenders', 'uasg')) {
            DB::table('public_bodies')->update([
                'uasg' => DB::raw("coalesce((select tenders.uasg from tenders where tenders.public_body_id = public_bodies.id order by tenders.id limit 1), '000000')"),
            ]);
        }

        if (! $this->hasIndex('public_bodies', ['company_id', 'uasg'])) {
            Schema::table('public_bodies', fn (Blueprint $table) => $table->index(['company_id', 'uasg']));
        }

        $this->dropIndexes('public_bodies', fn (array $i) => $i['columns'] === ['company_id', 'name'] && $i['unique']);

        if (! $this->hasIndex('public_bodies', ['company_id', 'name'])) {
            Schema::table('public_bodies', fn (Blueprint $table) => $table->index(['company_id', 'name']));
        }

        $this->dropIndexes('tenders', fn (array $i) => $i['columns'] === ['company_id', 'uasg']);

        if (Schema::hasColumn('tenders', 'uasg')) {
            Schema::table('tenders', fn (Blueprint $table) => $table->dropColumn('uasg'));
        }
    }

    /**
     * REV10-04: antes de sumir a UASG, órgãos de mesmo nome na mesma empresa (mesma entidade com várias
     * UASGs) ficam distinguíveis: "Prefeitura X (UASG 123456)".
     */
    private function renameDuplicateNames(): void
    {
        $groups = DB::table('public_bodies')->select(['id', 'company_id', 'name', 'uasg'])->orderBy('id')->get()
            ->groupBy(fn ($row) => $row->company_id.'|'.mb_strtolower(trim((string) $row->name)))
            ->filter(fn ($rows) => $rows->count() > 1);

        foreach ($groups as $rows) {
            foreach ($rows as $row) {
                $suffix = ' (UASG '.$row->uasg.')';

                DB::table('public_bodies')->where('id', $row->id)->update([
                    'name' => mb_substr(trim((string) $row->name), 0, 190 - mb_strlen($suffix)).$suffix,
                ]);
            }
        }
    }

    /**
     * @param  list<string>  $columns
     */
    private function hasIndex(string $table, array $columns, ?bool $unique = null): bool
    {
        foreach (Schema::getIndexes($table) as $index) {
            if ($index['columns'] === $columns && ($unique === null || $index['unique'] === $unique)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  callable(array<string, mixed>): bool  $matches
     */
    private function dropIndexes(string $table, callable $matches): void
    {
        foreach (Schema::getIndexes($table) as $index) {
            if (! $index['primary'] && $matches($index)) {
                Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropIndex($index['name']));
            }
        }
    }
};
