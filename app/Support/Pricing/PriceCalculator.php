<?php

namespace App\Support\Pricing;

use App\Enums\PriceVerdict;
use App\Support\Money;

/**
 * Fórmula da ADR-0007 com FRETE TOTAL (A01, item 6), só com inteiros. Função pura: sem banco, sem auth.
 * Regra (fonte da verdade: campo "rule" de tests/Fixtures/price-calculator-cases.json), com custo em centavos,
 * frete total em centavos (F = frete × 1000, na escala dos milésimos da quantidade q) e t, m em pontos-base:
 *   final = ⌈(custo×q + F) × 10000 ÷ (q × (10000 − t − m))⌉           (teto ao centavo, decisão P3)
 *   tributo = roundDiv(final×t, 10000);  margem = roundDiv((final − tributo − custo)×q − F, q)
 *   total = roundDiv(final×q, 1000)
 *   na referência: num = (ref − roundDiv(ref×t, 10000) − custo)×q − F; margem líquida = roundDiv(num, q);
 *   bp = roundDiv(num×10000, ref×q); total = roundDiv(num, 1000); compensa se bp ≥ margem desejada.
 * Sem arredondar o frete por unidade no meio. As contas são reescritas (quociente + resto) para nunca passar de
 * 64 bits com as entradas máximas; totais acima de 2^53 saem como float (o espelho JS faz o mesmo, e a tela mostra "—").
 * Espelho em JS: resources/js/pricing.js (mesmos vetores em tests/Fixtures/price-calculator-cases.json).
 */
final class PriceCalculator
{
    public const BASIS = 10000;

    /** Limite de decimal(14,2), em centavos. */
    public const MAX_FINAL_CENTS = 99999999999999;

    /** Mesmos limites do formulário: custo, frete e referência até 99.999.999,99; quantidade até 9.999.999.999,999. */
    public const MAX_INPUT_CENTS = 9999999999;

    public const MAX_QUANTITY_MILLI = 9999999999999;

    /** Maior inteiro exato em double (2^53 − 1): acima disso o total é aproximado (float). */
    public const MAX_EXACT_TOTAL = 9007199254740991;

    public const VERSION = 2;

    public static function calculate(PriceInput $input): PriceResult
    {
        if ($input->costCents <= 0) {
            throw new InvalidPriceInput('cost');
        }

        if ($input->referenceCents !== null && $input->referenceCents <= 0) {
            throw new InvalidPriceInput('reference_price');
        }

        if ($input->quantityMilli <= 0) {
            throw new InvalidPriceInput('quantity');
        }

        $divisor = self::BASIS - $input->taxBp - $input->marginBp;

        if ($divisor <= 0) {
            throw new InvalidPriceInput('margin_pct');
        }

        if (max($input->costCents, $input->freightCents, $input->referenceCents ?? 0) > self::MAX_INPUT_CENTS || $input->quantityMilli > self::MAX_QUANTITY_MILLI) {
            throw new PriceOutOfRange;
        }

        $cost = $input->costCents;
        $q = $input->quantityMilli;
        $freight = $input->freightCents * 1000; // F: frete total na escala dos milésimos

        // ⌈(custo×q + F)×10000 ÷ (q×divisor)⌉ sem estourar: F = a×q + r e custo+a = u×divisor/10000 + v/… (quociente + resto).
        $a = intdiv($freight, $q);
        $r = $freight % $q;
        $scaled = ($cost + $a) * self::BASIS;
        $u = intdiv($scaled, $divisor);
        $v = $scaled % $divisor;
        $final = $u + Money::ceilDiv($v * $q + $r * self::BASIS, $q * $divisor);

        if ($final > self::MAX_FINAL_CENTS) {
            throw new PriceOutOfRange;
        }

        $taxAtFinal = Money::roundDiv($final * $input->taxBp, self::BASIS);
        $reference = $input->referenceCents;

        $taxAtReference = $netMargin = $netBp = $netTotal = null;
        $verdict = null;

        if ($reference !== null) {
            $taxAtReference = Money::roundDiv($reference * $input->taxBp, self::BASIS);
            $perUnit = $reference - $taxAtReference - $cost;
            $netMargin = self::roundDivMinus($perUnit, $freight, $q);

            // num = perUnit×q − F e num×10000 precisam caber em 64 bits (num×10000 até a metade, como no roundDiv).
            if (abs($perUnit) > intdiv(PHP_INT_MAX, $q)) {
                throw new PriceOutOfRange;
            }

            $num = $perUnit * $q - $freight;

            if (abs($num) > intdiv(PHP_INT_MAX, 2 * self::BASIS)) {
                throw new PriceOutOfRange;
            }

            $netBp = self::roundDivSafe($num * self::BASIS, $reference, $q);
            $netTotal = Money::roundDiv($num, 1000);

            $verdict = $netBp >= $input->marginBp ? PriceVerdict::WorthIt : PriceVerdict::NotWorthIt;
        }

        return new PriceResult(
            input: $input,
            finalCents: $final,
            taxAtFinalCents: $taxAtFinal,
            marginAtFinalCents: self::roundDivMinus($final - $taxAtFinal - $cost, $freight, $q),
            finalTotalCents: self::totalOf($final, $q),
            taxAtReferenceCents: $taxAtReference,
            netMarginCents: $netMargin,
            netMarginBp: $netBp,
            netMarginTotalCents: $netTotal,
            verdict: $verdict,
        );
    }

    /**
     * roundDiv(m×q − f, q) (meio-para-cima afastando de zero) sem calcular m×q: f = a×q + r e o resto decide o arredondamento.
     */
    private static function roundDivMinus(int $m, int $f, int $q): int
    {
        $m -= intdiv($f, $q);
        $r = $f % $q;

        if ($m > 0) {
            return ($m - 1) + intdiv(2 * ($q - $r) + $q, 2 * $q);
        }

        if ($m < 0) {
            return -(-$m + intdiv(2 * $r + $q, 2 * $q));
        }

        return -intdiv(2 * $r + $q, 2 * $q);
    }

    /**
     * roundDiv(n, ref×q) (meio-para-cima afastando de zero) sem calcular ref×q quando ele passa de 64 bits:
     * nesse caso o quociente é 0 (|n| ≤ INT_MAX/2 < ref×q/2).
     */
    private static function roundDivSafe(int $n, int $reference, int $q): int
    {
        if ($reference > intdiv(PHP_INT_MAX, $q)) {
            return 0;
        }

        $d = $reference * $q;
        $quotient = intdiv(abs($n), $d);
        $rest = abs($n) % $d;
        $quotient += $rest >= $d - $rest ? 1 : 0;

        return $n < 0 ? -$quotient : $quotient;
    }

    /**
     * roundDiv(cents×q, 1000): exato em int; acima de 2^53 devolve o double mais próximo do valor exato (soma em
     * blocos de 10^7 e conversão do texto decimal, sem passar por float intermediário).
     */
    /**
     * Composição exibida do total (A02/REV11-02): custo, frete, tributo e margem em totais na quantidade, com a margem
     * como resto (total − custo − frete − tributo) para as partes fecharem exatamente com o total mostrado.
     * Só exibição: os valores guardados não mudam. Null quando algum total passa de 2^53 (a tela mostra "—").
     *
     * @return array{cost: int, freight: int, tax: int, margin: int, total: int}|null
     */
    public static function displayComposition(PriceResult $r): ?array
    {
        $i = $r->input;
        $cost = self::totalOf($i->costCents, $i->quantityMilli);
        $tax = self::totalOf($r->taxAtFinalCents, $i->quantityMilli);
        $total = $r->finalTotalCents;

        if (is_float($cost) || is_float($tax) || is_float($total)) {
            return null;
        }

        return ['cost' => $cost, 'freight' => $i->freightCents, 'tax' => $tax, 'margin' => $total - $cost - $i->freightCents - $tax, 'total' => $total];
    }

    public static function totalOf(int $cents, int $milli): int|float
    {
        $whole = intdiv($milli, 1000);
        $fraction = Money::roundDiv($cents * ($milli % 1000), 1000);
        $limbs = [];
        $rest = $cents;

        while ($rest > 0) {
            $limbs[] = $rest % 10_000_000;
            $rest = intdiv($rest, 10_000_000);
        }

        $carry = $fraction;
        $digits = [];

        foreach ($limbs as $limb) {
            $sum = $limb * $whole + $carry;
            $digits[] = $sum % 10_000_000;
            $carry = intdiv($sum, 10_000_000);
        }

        while ($carry > 0) {
            $digits[] = $carry % 10_000_000;
            $carry = intdiv($carry, 10_000_000);
        }

        $text = '';

        foreach (array_reverse($digits) as $i => $digit) {
            $text .= $i === 0 ? (string) $digit : str_pad((string) $digit, 7, '0', STR_PAD_LEFT);
        }

        $text = $text === '' ? '0' : $text;

        $exact = strlen($text) < 16 || (strlen($text) === 16 && $text <= (string) self::MAX_EXACT_TOTAL);

        return $exact ? (int) $text : $text + 0.0;
    }
}
