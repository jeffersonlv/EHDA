<?php

use App\Support\Money;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A01 (item 6): na calculadora o frete passa de "por unidade" para TOTAL.
 *
 * calculation_version é o marcador do formato: 1 = frete por unidade, 2 = frete total. up() converte só as linhas
 * de versão 1 (frete × quantidade, meio-para-cima ao centavo) e as marca com 2; down() faz o inverso nas de versão 2
 * (total ÷ quantidade, arredondado) e volta para 1. Tudo numa transação (só DML), então rodar de novo nunca converte
 * duas vezes. Se algum total não couber em decimal(14,2), aborta listando as simulações, sem alterar nada.
 */
return new class extends Migration
{
    private const COLUMN_MAX_CENTS = 99999999999999;

    public function up(): void
    {
        DB::transaction(function () {
            $tooBig = [];

            $this->each(1, function ($row, int $cents, int $milli) use (&$tooBig) {
                $total = Money::multiplyMilli($cents, $milli);

                if ($total === null || $total > self::COLUMN_MAX_CENTS) {
                    $tooBig[] = $row->uuid;
                }
            });

            if ($tooBig !== []) {
                throw new RuntimeException('O frete total de '.count($tooBig).' simulação(ões) não cabe na coluna (frete × quantidade): '.implode(', ', $tooBig).'. Nada foi alterado; corrija esses valores e rode de novo.');
            }

            $this->each(1, fn ($row, int $cents, int $milli) => $this->save($row->id, Money::multiplyMilli($cents, $milli) ?? 0, 2));
        });
    }

    public function down(): void
    {
        DB::transaction(fn () => $this->each(2, fn ($row, int $cents, int $milli) => $this->save($row->id, $cents === 0 ? 0 : Money::roundDiv($cents * 1000, $milli), 1)));
    }

    /**
     * Linhas da versão dada; o frete zero também troca de versão (sem mudar o valor).
     *
     * @param  callable(object, int, int): mixed  $callback  (linha, centavos do frete, quantidade em milésimos)
     */
    private function each(int $version, callable $callback): void
    {
        DB::table('price_simulations')->where('calculation_version', $version)->select(['id', 'uuid', 'freight', 'quantity'])->orderBy('id')
            ->chunkById(200, function ($rows) use ($callback) {
                foreach ($rows as $row) {
                    $callback($row, Money::toCents((string) $row->freight), max(Money::quantityToMilli((string) $row->quantity) ?? 0, 1));
                }
            });
    }

    private function save(int $id, int $cents, int $version): void
    {
        DB::table('price_simulations')->where('id', $id)->update(['freight' => Money::fromCents($cents), 'calculation_version' => $version]);
    }
};
