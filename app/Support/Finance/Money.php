<?php

namespace App\Support\Finance;

/**
 * Aritmética de dinheiro do financeiro (A06): centavos inteiros, nunca float (RF1).
 */
final class Money
{
    /**
     * Divisão inteira com arredondamento "meio para cima". Só para valores não negativos e divisor positivo.
     */
    public static function roundDiv(int $numerator, int $denominator): int
    {
        if ($denominator <= 0 || $numerator < 0) {
            throw new \InvalidArgumentException('roundDiv exige numerador >= 0 e divisor > 0.');
        }

        return intdiv(2 * $numerator + $denominator, 2 * $denominator);
    }

    /**
     * "49.00", "49" ou "1234.5" (decimal canônico, ponto) → centavos, sem float. Inválido ou negativo → null.
     */
    public static function fromDecimal(string $value): ?int
    {
        if (preg_match('/^(\d{1,9})(?:\.(\d{1,2}))?$/', $value, $m) !== 1) {
            return null;
        }

        return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '0', 2, '0');
    }

    /** Centavos → "R$ 1.234,56" (só na borda da tela). */
    public static function brl(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';

        return 'R$ '.$sign.number_format(intdiv(abs($cents), 100), 0, ',', '.').','.str_pad((string) (abs($cents) % 100), 2, '0', STR_PAD_LEFT);
    }

    /** Basis points → "2,00%". */
    public static function percentBp(int $bp): string
    {
        return number_format($bp / 100, 2, ',', '.').'%';
    }
}
