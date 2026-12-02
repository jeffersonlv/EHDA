<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;

/**
 * Compara quantidades decimais (até 3 casas) sem float, em milésimos inteiros.
 */
final class DecimalQuantity
{
    /**
     * Converte "10", "10.5", "0.001" etc. em milésimos (10000, 10500, 1).
     *
     * @throws InvalidArgumentException quando o valor não é decimal válido ou tem mais de 3 casas.
     */
    public static function toThousandths(string $value): int
    {
        $value = trim($value);

        if (preg_match('/^(-?)(\d+)(?:\.(\d{1,3}))?$/', $value, $m) !== 1) {
            throw new InvalidArgumentException("Quantidade inválida: \"{$value}\".");
        }

        $thousandths = (int) $m[2] * 1000 + (int) str_pad($m[3] ?? '', 3, '0');

        return $m[1] === '-' ? -$thousandths : $thousandths;
    }

    public static function equals(string $a, string $b): bool
    {
        return self::toThousandths($a) === self::toThousandths($b);
    }
}
