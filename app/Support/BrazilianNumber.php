<?php

namespace App\Support;

/**
 * Entrada numérica brasileira (REV3-03 / REV4-07): único parser com heurística de milhar.
 *
 * Risco R1: usar SOMENTE na borda (Form Requests e controllers). Serviços e classes puras recebem decimal canônico
 * (ponto decimal, sem milhar) e usam Money::scaled/quantityToMilli, que não interpretam heurística: reler "1.500"
 * canônico (1,5 com 3 casas) como milhar multiplicaria o valor por 1000. Garantido por tests/Arch.
 *
 * Espelho em JS: parseNumber em resources/js/pricing.js. Casos: tests/Fixtures/br-number-cases.json.
 */
final class BrazilianNumber
{
    /**
     * "1.234,5" → "1234.5"; "1.234" → "1234"; "0.5" → "0.5"; inválido → devolve o texto sem espaços, como veio.
     */
    public static function parse(string $value): string
    {
        $text = preg_replace('/\s+/u', '', $value) ?? preg_replace('/\s+/', '', $value) ?? $value; // UTF-8 inválido: devolve como veio (REV7-03)

        return self::tryParse($text) ?? $text;
    }

    /**
     * Valor em reais digitado em campo de preço: aceita o prefixo "R$" (com ou sem espaço), que a tela do
     * resultado deixava sem total (A01, item 5). Fora isso, igual a parse().
     */
    public static function parseMoney(string $value): string
    {
        return self::parse(preg_replace('/^\s*R\$\s*/iu', '', $value) ?? $value);
    }

    /**
     * Decimal canônico (ponto) ou null se a entrada não é um número reconhecível.
     */
    public static function tryParse(string $text): ?string
    {
        $text = preg_replace('/\s+/u', '', $text) ?? $text;

        if (preg_match('/^(-?)(\d+|[1-9]\d{0,2}(?:\.\d{3})+),(\d+)$/', $text, $m) === 1) {
            return $m[1].str_replace('.', '', $m[2]).'.'.$m[3];
        }

        if (preg_match('/^-?\d+$/', $text) === 1 || preg_match('/^-?\d+\.\d+$/', $text) === 1 && preg_match('/^-?[1-9]\d{0,2}\.\d{3}$/', $text) !== 1) {
            return $text;
        }

        if (preg_match('/^(-?)([1-9]\d{0,2}(?:\.\d{3})+)$/', $text, $m) === 1) {
            return $m[1].str_replace('.', '', $m[2]);
        }

        return null;
    }
}
