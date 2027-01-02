<?php

namespace App\Services\TwoFactor;

/** Códigos de uso único para entrar sem o celular. */
class RecoveryCodes
{
    private const AMOUNT = 8;

    /** Sem i, l, o, 0 e 1, que se confundem no papel. */
    private const LETTERS = 'abcdefghjkmnpqrstuvwxyz23456789';

    /** @return list<string> */
    public static function generate(): array
    {
        return array_map(fn () => self::part().'-'.self::part(), range(1, self::AMOUNT));
    }

    /**
     * @param  list<string>  $codes
     * @return list<string>|null os que sobram, ou nulo se o código não está na lista
     */
    public static function spend(array $codes, string $code): ?array
    {
        $code = self::normalize($code);
        $remaining = array_filter($codes, fn (string $c) => ! hash_equals(self::normalize($c), $code));

        return count($remaining) < count($codes) ? array_values($remaining) : null;
    }

    private static function normalize(string $code): string
    {
        return (string) preg_replace('/[^a-z0-9]/', '', strtolower($code));
    }

    private static function part(): string
    {
        $part = '';
        for ($i = 0; $i < 5; $i++) {
            $part .= self::LETTERS[random_int(0, strlen(self::LETTERS) - 1)];
        }

        return $part;
    }
}
