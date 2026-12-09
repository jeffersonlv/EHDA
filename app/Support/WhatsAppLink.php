<?php

namespace App\Support;

/**
 * Link wa.me para um telefone marcado como WhatsApp (A05).
 *
 * O número gravado segue como digitado; o link sai só dos dígitos normalizados, aqui, na exibição.
 * Telefone inválido (letras, '+' fora do início, poucos ou muitos dígitos) não gera link e não gera erro.
 */
final class WhatsAppLink
{
    public static function url(?string $phone, bool $isWhatsapp): ?string
    {
        if (! $isWhatsapp) {
            return null;
        }

        $number = self::internationalDigits($phone);

        return $number === null ? null : 'https://wa.me/'.$number;
    }

    /**
     * Dígitos com DDI, ou null quando o telefone não serve para um link.
     */
    public static function internationalDigits(?string $phone): ?string
    {
        $raw = trim((string) $phone);

        if ($raw === '') {
            return null;
        }

        // Só dígitos, espaços, parênteses e hífen; um '+' apenas no início.
        if (preg_match('/[^0-9()+\-\s]/', $raw) === 1) {
            return null;
        }

        $hasPlus = str_starts_with($raw, '+');

        if (! $hasPlus && str_contains($raw, '+')) {
            return null;
        }

        if (substr_count($raw, '+') > 1) {
            return null;
        }

        $digits = (string) preg_replace('/\D/', '', $raw);

        if ($hasPlus) {
            $number = $digits;
        } elseif (str_starts_with($digits, '00')) {
            // Prefixo internacional 00 (ex.: 0055...).
            $number = substr($digits, 2);
        } else {
            // Sem DDI: DDD brasileiro (10 ou 11 dígitos) recebe 55; a tronco 0 do DDD sai antes.
            $local = str_starts_with($digits, '0') ? substr($digits, 1) : $digits;
            $number = in_array(strlen($local), [10, 11], true) ? '55'.$local : $digits;
        }

        $length = strlen($number);

        return $length >= 10 && $length <= 15 ? $number : null;
    }
}
