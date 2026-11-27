<?php

namespace App\Support;

use Illuminate\Support\Arr;

/**
 * Lê as cores de resources/design/tokens.json (a mesma fonte do Tailwind), para o
 * que não passa pelo CSS — ex.: <meta name="theme-color">.
 */
final class DesignTokens
{
    /** @var array<string, mixed>|null */
    private static ?array $colors = null;

    /**
     * @param  string  $path  ex.: "ink", "brand.600"
     */
    public static function color(string $path): string
    {
        self::$colors ??= json_decode((string) file_get_contents(resource_path('design/tokens.json')), true)['colors'] ?? [];

        $value = Arr::get(self::$colors, $path);

        if (is_array($value)) {
            $value = $value['DEFAULT'] ?? null;
        }

        return is_string($value) ? $value : '';
    }
}
