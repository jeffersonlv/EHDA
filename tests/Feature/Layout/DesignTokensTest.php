<?php

use Symfony\Component\Finder\Finder;

function bladeViews(): array
{
    $files = [];

    foreach (Finder::create()->files()->in(resource_path('views'))->name('*.blade.php') as $file) {
        $files[$file->getRelativePathname()] = $file->getContents();
    }

    return $files;
}

it('uses no literal hex colors in Blade views', function () {
    foreach (bladeViews() as $name => $content) {
        // E-mails (A03b) não carregam o CSS do sistema: cores e estilos ficam inline, por exigência dos clientes de e-mail.
        if (str_starts_with($name, 'emails/')) {
            continue;
        }

        expect(preg_match('/(?<![\w&])#(?:[0-9a-fA-F]{8}|[0-9a-fA-F]{6}|[0-9a-fA-F]{3,4})\b/', $content, $m))
            ->toBe(0, "{$name}: ".($m[0] ?? ''));
    }
});

it('never uses unescaped Blade output', function () {
    foreach (bladeViews() as $name => $content) {
        expect($content)->not->toContain('{!!', $name);
    }
});

it('uses no inline styles or scripts (CSP)', function () {
    foreach (bladeViews() as $name => $content) {
        // A CSP vale para as páginas do sistema; o e-mail (A03b) é aberto fora dele e precisa de estilo inline.
        if (str_starts_with($name, 'emails/')) {
            expect($content)->not->toMatch('/<script\b/', $name);

            continue;
        }

        expect($content)->not->toMatch('/\sstyle=/', $name)
            ->and($content)->not->toMatch('/<style\b/', $name)
            ->and($content)->not->toMatch('/<script\b/', $name)
            ->and($content)->not->toMatch('/\son[a-z]+=/', $name);
    }
});

it('loads no external resources', function () {
    foreach (bladeViews() as $name => $content) {
        expect($content)->not->toMatch('#(src|href)=["\']https?://#', $name);
    }

    expect(file_get_contents(resource_path('css/fonts.css')))->not->toContain('http')
        ->and(file_get_contents(resource_path('css/app.css')))->not->toContain('http');
});

it('reads the theme color from the design tokens', function () {
    $tokens = json_decode(file_get_contents(resource_path('design/tokens.json')), true);

    $this->get('/login')->assertSee('<meta name="theme-color" content="'.$tokens['colors']['ink']['DEFAULT'].'">', false);

    expect($tokens['colors']['brand']['600'])->toBe('#006437') // M7: verde do tom Palmeiras (ADR-0011)
        ->and($tokens['colors']['brand']['DEFAULT'])->toBe($tokens['colors']['brand']['600'])
        ->and($tokens['colors']['success'])->not->toBe($tokens['colors']['brand']);
});

it('keeps WCAG AA contrast for white text on the brand shades used as backgrounds (M7)', function () {
    $brand = json_decode(file_get_contents(resource_path('design/tokens.json')), true)['colors']['brand'];
    $luminance = function (string $hex): float {
        $channel = fn (int $v) => ($c = $v / 255) <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        [$r, $g, $b] = array_map(fn ($i) => $channel(hexdec(substr($hex, $i, 2))), [1, 3, 5]);

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    };

    foreach (['500', '600', '700', '800', '900', '950'] as $shade) {
        expect((1.05) / ($luminance($brand[$shade]) + 0.05))->toBeGreaterThanOrEqual(4.5, "brand-{$shade}");
    }
});
