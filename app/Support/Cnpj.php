<?php

namespace App\Support;

/**
 * CNPJ numérico e alfanumérico (vigente desde julho/2026, P8/D14).
 *
 * 12 primeiros caracteres em [0-9A-Z] e 2 dígitos verificadores numéricos.
 * Cálculo pelo módulo 11 sobre (código ASCII − 48) de cada caractere, que coincide
 * com o cálculo antigo quando o CNPJ é só numérico.
 */
final class Cnpj
{
    public static function normalize(?string $value): string
    {
        return strtoupper((string) preg_replace('/[\s.\/-]/', '', (string) $value));
    }

    public static function isValid(?string $value): bool
    {
        $cnpj = self::normalize($value);

        if (! preg_match('/^[0-9A-Z]{12}[0-9]{2}$/', $cnpj)) {
            return false;
        }

        if (preg_match('/^(.)\1{13}$/', $cnpj)) {
            return false;
        }

        return substr($cnpj, 12, 2) === self::checkDigits(substr($cnpj, 0, 12));
    }

    /**
     * Dígitos verificadores para a base de 12 caracteres.
     */
    public static function checkDigits(string $base): string
    {
        $base = strtoupper($base);
        $first = self::digit($base, [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]);
        $second = self::digit($base.$first, [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]);

        return $first.$second;
    }

    public static function format(?string $value): string
    {
        $cnpj = self::normalize($value);

        if (strlen($cnpj) !== 14) {
            return $cnpj;
        }

        return sprintf('%s.%s.%s/%s-%s', substr($cnpj, 0, 2), substr($cnpj, 2, 3), substr($cnpj, 5, 3), substr($cnpj, 8, 4), substr($cnpj, 12, 2));
    }

    /**
     * @param  list<int>  $weights
     */
    private static function digit(string $chars, array $weights): int
    {
        $sum = 0;

        foreach ($weights as $i => $weight) {
            $sum += (ord($chars[$i]) - 48) * $weight;
        }

        $rest = $sum % 11;

        return $rest < 2 ? 0 : 11 - $rest;
    }
}
