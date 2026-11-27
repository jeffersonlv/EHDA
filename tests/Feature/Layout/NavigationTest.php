<?php

use Illuminate\Support\Facades\Route;

it('renders the sidebar, the mobile bar and the bottom navigation with their aria labels', function () {
    $this->actingAs(memberFor())->get('/dashboard')
        ->assertOk()
        ->assertSee('aria-label="Menu principal"', false)
        ->assertSee('aria-label="Navegação principal"', false)
        ->assertSee('aria-label="Abrir menu"', false)
        ->assertSee('aria-label="Fechar menu"', false)
        ->assertSee('role="dialog"', false)
        ->assertSee('aria-modal="true"', false)
        ->assertSee('x-data="navDrawer"', false)
        ->assertSee('Pular para o conteúdo')
        ->assertSee('id="conteudo"', false);
});

it('marks the current page with aria-current', function () {
    $html = $this->actingAs(memberFor())->get('/dashboard')->getContent();

    // Menu lateral, gaveta e navegação inferior.
    expect(substr_count($html, 'aria-current="page"'))->toBe(3);
});

it('hides navigation items whose routes do not exist yet', function () {
    $html = $this->actingAs(companyAdminFor())->get('/dashboard')->getContent();

    foreach (['Editais', 'Órgãos públicos', 'Fornecedores', 'Produtos e segmentos', 'Orçamentos', 'Calculadora', 'Documentações', 'Configurações'] as $label) {
        expect($html)->not->toContain('>'.$label.'<');
    }

    expect(Route::has('tenders.index'))->toBeFalse()
        ->and($html)->toContain('Dashboard')
        ->and($html)->toContain('Início');
});

it('shows the user name, role label and company name', function () {
    $user = memberFor(attributes: ['name' => 'Marina Souza']);

    $this->actingAs($user)->get('/dashboard')
        ->assertSee('Marina Souza')
        ->assertSee('Operador')
        ->assertSee('MS')
        ->assertSee($user->company->name)
        ->assertSee('Empresa');

    $this->actingAs(platformAdmin(['name' => 'Ana Admin']))->get('/admin')
        ->assertSee('Ana Admin')
        ->assertSee('Administrador da plataforma')
        ->assertSee('Administração da plataforma');
});

it('logs out from the layout via POST forms only', function () {
    $html = $this->actingAs(memberFor())->get('/dashboard')->getContent();

    expect(substr_count($html, 'action="'.route('logout').'"'))->toBe(2)
        ->and($html)->not->toContain('href="'.route('logout').'"');
});
