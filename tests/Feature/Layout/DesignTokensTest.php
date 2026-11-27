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

    expect($tokens['colors']['brand']['600'])->toBe('#1F4FD1')
        ->and($tokens['colors']['success'])->not->toBe($tokens['colors']['brand']);
});
