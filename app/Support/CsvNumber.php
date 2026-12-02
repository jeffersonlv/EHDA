<?php

namespace App\Support;

/**
 * Número que o próprio sistema formatou para o CSV (ex.: margem negativa "-5,50"): sai como veio, sem o
 * apóstrofo anti-fórmula, para o Excel ler como número (REV4-01). Nunca use com texto vindo do usuário.
 */
final class CsvNumber
{
    public function __construct(public readonly string $text) {}

    public static function of(?string $text): ?self
    {
        return $text === null ? null : new self($text);
    }
}
