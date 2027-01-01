<?php

// Os tokens do modo escuro (resources/design/tokens.json › darkColors) precisam existir no claro,
// senão uma cor sobrescrita não tem efeito e o tema escuro fica com cor errada.

$tokens = json_decode((string) file_get_contents(__DIR__.'/../../resources/design/tokens.json'), true);

/** @return array<string, string> caminho "brand-600" => valor hex */
function flattenTokens(array $tree, string $prefix = ''): array
{
    $out = [];
    foreach ($tree as $key => $value) {
        if (str_starts_with((string) $key, '$')) {
            continue;
        }
        // DEFAULT é o próprio nome do grupo (ink.DEFAULT = ink).
        $path = $key === 'DEFAULT' ? $prefix : ($prefix === '' ? (string) $key : $prefix.'-'.$key);
        if (is_array($value)) {
            $out += flattenTokens($value, $path);
        } else {
            $out[$path] = (string) $value;
        }
    }

    return $out;
}

it('overrides only tokens that exist in the light palette', function () use ($tokens) {
    $light = flattenTokens($tokens['colors']);
    $dark = flattenTokens($tokens['darkColors'] ?? []);

    expect($dark)->not->toBeEmpty();
    foreach (array_keys($dark) as $path) {
        expect(array_key_exists($path, $light))->toBeTrue("token de modo escuro sem par no claro: {$path}");
    }
});

it('uses six-digit hex values in both palettes', function () use ($tokens) {
    foreach (array_merge(flattenTokens($tokens['colors']), flattenTokens($tokens['darkColors'] ?? [])) as $path => $hex) {
        expect($hex)->toMatch('/^#[0-9A-Fa-f]{6}$/', "valor inválido em {$path}");
    }
});

it('keeps the dark text colors readable on the dark surface', function () use ($tokens) {
    $dark = flattenTokens($tokens['darkColors']);
    $surface = $dark['surface'] ?? null;

    expect($surface)->not->toBeNull();
    foreach (['ink', 'ink-soft', 'ink-muted', 'brand-link', 'danger-fg', 'success-fg', 'warning-fg'] as $path) {
        $fg = $dark[$path] ?? flattenTokens($tokens['colors'])[$path];
        expect(contrastRatio($fg, $surface))->toBeGreaterThanOrEqual(4.5, "{$path} sobre a superfície escura");
    }
});

function contrastRatio(string $a, string $b): float
{
    $lum = function (string $hex): float {
        $channels = array_map(fn (int $c) => $c / 255, [hexdec(substr($hex, 1, 2)), hexdec(substr($hex, 3, 2)), hexdec(substr($hex, 5, 2))]);
        $linear = array_map(fn (float $c) => $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4, $channels);

        return 0.2126 * $linear[0] + 0.7152 * $linear[1] + 0.0722 * $linear[2];
    };
    [$hi, $lo] = $lum($a) >= $lum($b) ? [$lum($a), $lum($b)] : [$lum($b), $lum($a)];

    return ($hi + 0.05) / ($lo + 0.05);
}
