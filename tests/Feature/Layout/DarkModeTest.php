<?php

// Modo claro/escuro: o tema é escolhido no navegador (localStorage), sem dado de empresa no servidor.

it('loads the theme script in the head, before the body paints', function () {
    $html = $this->get('/login')->getContent();

    $head = strpos($html, '</head>');
    expect(strpos($html, 'js/theme-init.js'))->not->toBeFalse()->toBeLessThan($head);
});

it('offers the system, light and dark choices in the account menu and the mobile drawer', function () {
    $html = $this->actingAs(memberFor())->get('/dashboard')->getContent();

    expect(substr_count($html, 'x-data="themeMode"'))->toBe(2);
    expect(substr_count($html, 'aria-label="Tema"'))->toBe(2);
    expect($html)->toContain('Sistema')->toContain('Claro')->toContain('Escuro');
});

it('keeps the theme choice out of the server and out of the database', function () {
    $html = $this->actingAs(memberFor())->get('/dashboard')->getContent();

    expect($html)->not->toContain('ehda.theme');
    expect($html)->toContain('x-on:click="chooseDark"');
});
