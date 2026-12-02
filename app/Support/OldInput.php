<?php

namespace App\Support;

/**
 * Entrada antiga (old()) vem do cliente: um campo forjado como array não pode derrubar a tela (REV4-02, REV5-01).
 */
final class OldInput
{
    /**
     * Mantém só os campos pedidos; tudo que não for texto ou número vira ''.
     *
     * @param  array<mixed>  $row
     * @param  list<string>  $fields
     * @return array<string, string>
     */
    public static function scalars(array $row, array $fields): array
    {
        $clean = [];

        foreach ($fields as $field) {
            $value = $row[$field] ?? '';
            $clean[$field] = is_string($value) || is_int($value) ? (string) $value : '';
        }

        return $clean;
    }

    public static function string(mixed $value, string $default = ''): string
    {
        return is_string($value) ? $value : $default;
    }
}
