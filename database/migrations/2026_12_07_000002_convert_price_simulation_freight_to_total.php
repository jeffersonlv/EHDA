<?php

use App\Support\Money;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A01 (item 6): na calculadora o frete passa de "por unidade" para TOTAL. As simulações já salvas mantêm o
 * resultado: frete total = frete por unidade × quantidade, arredondado ao centavo (meio-para-cima). down() faz o
 * caminho inverso (total ÷ quantidade, arredondado). O limite da coluna decimal(14,2) vale como teto da conversão.
 */
return new class extends Migration
{
    private const COLUMN_MAX_CENTS = 99999999999999;

    public function up(): void
    {
        $this->convert(fn (int $cents, int $milli) => Money::multiplyMilli($cents, $milli) ?? self::COLUMN_MAX_CENTS);
    }

    public function down(): void
    {
        $this->convert(fn (int $cents, int $milli) => $cents === 0 ? 0 : Money::roundDiv($cents * 1000, $milli));
    }

    /**
     * @param  callable(int, int): int  $conversion  (centavos do frete, quantidade em milésimos) → novos centavos
     */
    private function convert(callable $conversion): void
    {
        DB::table('price_simulations')->select(['id', 'freight', 'quantity'])->orderBy('id')->chunkById(200, function ($rows) use ($conversion) {
            foreach ($rows as $row) {
                $milli = Money::quantityToMilli(number_format((float) $row->quantity, 3, '.', '')) ?? 0;
                $cents = Money::toCents((string) $row->freight);

                if ($milli <= 0 || $cents === 0) {
                    continue;
                }

                DB::table('price_simulations')->where('id', $row->id)->update([
                    'freight' => Money::fromCents(min($conversion($cents, $milli), self::COLUMN_MAX_CENTS)),
                ]);
            }
        });
    }
};
