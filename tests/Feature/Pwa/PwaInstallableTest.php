<?php

/*
| PWA instalável (Android e iPhone): manifest válido, ícones publicados, meta tags de instalação na página
| e service worker presente com handler de fetch (exigido pelo Chrome para oferecer "Instalar app").
*/

it('publica um manifest de app instalável com ícones de 192, 512 e maskable', function () {
    $manifest = json_decode(file_get_contents(public_path('manifest.webmanifest')), true, flags: JSON_THROW_ON_ERROR);

    expect($manifest['name'])->toBe('EHDA')
        ->and($manifest['short_name'])->toBe('EHDA')
        ->and($manifest['start_url'])->toBe('/')
        ->and($manifest['scope'])->toBe('/')
        ->and($manifest['display'])->toBe('standalone')
        ->and($manifest['lang'])->toBe('pt-BR');

    $sizes = collect($manifest['icons'])->pluck('sizes')->all();
    expect($sizes)->toContain('192x192', '512x512');
    expect(collect($manifest['icons'])->pluck('purpose')->all())->toContain('maskable');

    foreach ($manifest['icons'] as $icon) {
        expect(file_exists(public_path(ltrim($icon['src'], '/'))))->toBeTrue($icon['src']);
    }
});

it('liga a página ao manifest e às meta tags de instalação no iPhone', function () {
    $html = $this->get(route('login'))->assertOk()->getContent();

    expect($html)
        ->toContain('rel="manifest"')
        ->toContain('manifest.webmanifest')
        ->toContain('name="apple-mobile-web-app-capable"')
        ->toContain('name="apple-mobile-web-app-title"')
        ->toContain('rel="apple-touch-icon"');
});

it('mantém o service worker com handler de fetch e sem cache de páginas privadas', function () {
    $worker = file_get_contents(public_path('sw.js'));

    expect($worker)
        ->toContain("addEventListener('fetch'")
        ->not->toContain('caches.')
        ->not->toContain('cache.put');
});
