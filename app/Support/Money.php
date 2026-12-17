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
     * R1b: valor reexibido em formulário, sempre em pt-BR. Recebe o decimal CANÔNICO (banco ou old() já normalizado pelo
     * Form Request): "1234.56" → "1.234,56"; "11.20" → "11,20". A fração é mantida como veio. Texto que não é
     * decimal canônico (entrada inválida devolvida pelo parser) passa como está, para o usuário corrigir.
     */
    public static function input(mixed $decimal): string
    {
        if (! is_string($decimal)) {
            return '';
        }

        if (! self::inputFormattingEnabled()) {
            return $decimal;
        }

        if (preg_match('/^(-?)(\d+)(?:\.(\d+))?$/', $decimal, $m) !== 1) {
            return $decimal;
        }

        $int = (string) preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $m[2]);

        return $m[1].$int.(isset($m[3]) ? ','.$m[3] : '');
    }

    /**
     * Quantidade ou percentual em formulário: como input(), sem zeros à direita da fração ("1.500" → "1,5"; "1500.000" → "1.500").
     */
    public static function inputTrim(mixed $decimal): string
    {
        if (is_string($decimal) && preg_match('/^-?\d+\.\d+$/', $decimal) === 1) {
            $decimal = rtrim(rtrim($decimal, '0'), '.');
        }

        return self::input($decimal);
    }

    /**
     * Configuração por empresa (Configurações › Empresa): ligada (padrão) reexibe valores em pt-BR nos campos;
     * desligada, o campo mostra o decimal como está, para digitar livre. Sem usuário autenticado (fila, CLI), vale o padrão.
     */
    public static function inputFormattingEnabled(): bool
    {
        if (! app()->bound('auth')) {
            return true;
        }

        $company = auth()->user()?->company;

        return $company === null || $company->inputFormattingEnabled();
    }

    /**
     * Divisão inteira com meio-para-cima simétrico (meio centavo se afasta do zero): 2,5 → 3; −312,5 → −313 (M4, 2.1).
     * Sem float: 2·|n| + |d| nunca passa de PHP_INT_MAX nos limites da calculadora; se passar, OverflowException.
     */
    public static function roundDiv(int $n, int $d): int
    {
        if ($d === 0) {
            throw new \DivisionByZeroError('Division by zero');
        }

        $numerator = abs($n);
        $denominator = abs($d);

        if ($numerator > intdiv(PHP_INT_MAX - $denominator, 2)) {
            throw new \OverflowException('Integer overflow in roundDiv.');
        }

        $quotient = intdiv(2 * $numerator + $denominator, 2 * $denominator);

        return ($n < 0) === ($d < 0) ? $quotient : -$quotient;
    }

    /**
     * Teto da divisão (n ≥ 0, d > 0): usado só no valor final da calculadora (decisão P3).
     */
    public static function ceilDiv(int $n, int $d): int
    {
        if ($d <= 0 || $n < 0) {
            throw new \InvalidArgumentException('ceilDiv expects n >= 0 and d > 0.');
        }

        if ($n > PHP_INT_MAX - $d) {
            throw new \OverflowException('Integer overflow in ceilDiv.');
        }

        return intdiv($n + $d - 1, $d);
    }

    /**
     * Valor unitário (centavos) × quantidade (milésimos), meio-para-cima; null em estouro (a tela mostra "—").
     */
    public static function multiplyMilli(int $cents, int $milli): ?int
    {
        if ($cents === 0 || $milli === 0) {
            return 0;
        }

        if (abs($cents) > intdiv(PHP_INT_MAX - 1000, 2 * $milli)) {
            return null;
        }

        return self::roundDiv($cents * $milli, 1000);
    }

    /**
     * Decimal com ponto e até $decimals casas ("8.5", "11", "0.001") → inteiro escalado (850 com 2 casas).
     * Mais casas do que o permitido, sinal ou lixo → null (a entrada nunca é arredondada).
     */
    public static function scaled(string $decimal, int $decimals): ?int
    {
        if (preg_match('/^(\d{1,12})(?:\.(\d{1,'.$decimals.'}))?$/', $decimal, $m) !== 1) {
            return null;
        }

        return ((int) $m[1]) * (10 ** $decimals) + (int) str_pad($m[2] ?? '', $decimals, '0');
    }

    /**
     * "8.5" → 850 (centésimos de ponto percentual); null se inválido. Só decimal canônico (R1).
     */
    public static function percentToBasisPoints(string $percent): ?int
    {
        return self::scaled($percent, 2);
    }

    /**
     * "400" → 400000, "12.5" → 12500 (milésimos); null se inválido. Só decimal canônico (R1).
     */
    public static function quantityToMilli(string $quantity): ?int
    {
        return self::scaled($quantity, 3);
    }

    /**
     * 2447 → "24,47%" (sempre 2 casas).
     */
    public static function formatPercent(int $bp): string
    {
        $abs = abs($bp);

        return ($bp < 0 ? '-' : '').number_format(intdiv($abs, 100), 0, ',', '.').','.str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT).'%';
    }

    /**
     * 12500 → "12,5" (milésimos sem zeros à direita), para exibir a quantidade.
     */
    public static function formatMilli(int $milli): string
    {
        $frac = rtrim(str_pad((string) ($milli % 1000), 3, '0', STR_PAD_LEFT), '0');

        return number_format(intdiv($milli, 1000), 0, ',', '.').($frac === '' ? '' : ','.$frac);
    }

    /**
     * 12500 (milésimos) → "12.500" (decimal do banco, 3 casas).
     */
    public static function fromMilli(int $milli): string
    {
        return intdiv($milli, 1000).'.'.str_pad((string) ($milli % 1000), 3, '0', STR_PAD_LEFT);
    }
}
