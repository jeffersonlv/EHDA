<?php

namespace App\Support;

/**
 * Aritmética de dinheiro em centavos inteiros (D5): sem float e sem pacote.
 */
final class Money
{
    /**
     * "11.20" (decimal do banco) → 1120.
     */
    public static function toCents(string $decimal): int
    {
        $decimal = trim($decimal);
        $negative = str_starts_with($decimal, '-');
        [$int, $frac] = array_pad(explode('.', ltrim($decimal, '-+')), 2, '');
        $cents = ((int) $int) * 100 + (int) str_pad(substr($frac, 0, 2), 2, '0');

        return $negative ? -$cents : $cents;
    }

    public static function fromCents(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $cents = abs($cents);

        return $sign.intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    /**
     * Centavos × quantidade com até 3 casas ("400", "12.500"), meio para cima.
     * Devolve null em estouro de inteiro (a tela mostra "—").
     */
    public static function multiply(int $cents, string $quantity): ?int
    {
        [$int, $frac] = array_pad(explode('.', trim($quantity)), 2, '');
        $milli = ((int) $int) * 1000 + (int) str_pad(substr($frac, 0, 3), 3, '0');

        if ($milli === 0 || $cents === 0) {
            return 0;
        }

        if ($cents > intdiv(PHP_INT_MAX - 500, $milli)) {
            return null;
        }

        return intdiv($cents * $milli + 500, 1000);
    }

    public static function add(int $a, int $b): ?int
    {
        return $a > PHP_INT_MAX - $b ? null : $a + $b;
    }

    /**
     * 480000 → "R$ 4.800,00".
     */
    public static function format(int $cents): string
    {
        $abs = abs($cents);

        return ($cents < 0 ? '-' : '').'R$ '.number_format(intdiv($abs, 100), 0, ',', '.').','.str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);
    }

    /**
     * Aceita "11,80", "1.234,56" e "11.8" e devolve o decimal com ponto ("11.80"); o resto passa como veio.
     */
    public static function parse(string $value): string
    {
        $value = str_replace(' ', '', trim($value));

        if (str_contains($value, ',')) {
            $value = str_replace(['.', ','], ['', '.'], $value);
        }

        return $value;
    }

    /**
     * Valor do banco com vírgula e sem zeros à direita desnecessários, para formulários ("11,2" → "11,20").
     */
    public static function input(?string $decimal): string
    {
        return $decimal === null ? '' : str_replace('.', ',', $decimal);
    }
}
