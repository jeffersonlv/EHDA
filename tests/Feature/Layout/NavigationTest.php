<?php

use App\Models\Company;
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
    $manager = memberFor(role: 'manager');
    $admin = companyAdminFor();

    // M6b acendeu Configurações (só Admin).
    expect($this->actingAs($manager)->get('/dashboard')->getContent())->not->toContain('>Configurações<');
    $html = $this->actingAs($admin)->get('/dashboard')->getContent();
    expect($html)->toContain('>Configurações<');

    // M1 acendeu os cadastros, o M2 Editais, o M3 Orçamentos e o M4 Calculadora (D9 do M0).
    foreach (['Calculadora', 'Orçamentos', 'Editais', 'Órgãos públicos', 'Fornecedores', 'Produtos e segmentos', 'Documentações'] as $label) {
        expect($html)->toContain('>'.$label.'<');
    }

    expect(Route::has('quotes.index'))->toBeTrue()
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

it('shows a long company name in full on the desktop top bar (QA-05)', function () {
    $company = Company::factory()->create(['name' => str_repeat('Comércio de Materiais Hospitalares ', 3).'Ltda']);
    $html = $this->actingAs(memberFor($company))->get('/dashboard')->getContent();

    expect($html)->toMatch('/<strong class="[^"]*break-words[^"]*">'.preg_quote(e($company->name), '/').'<\/strong>/')
        ->and($html)->not->toMatch('/<strong class="[^"]*truncate[^"]*">'.preg_quote(e($company->name), '/').'/');
});

it('keeps the CNPJ in one line and the status badge at content width on /admin (QA-05)', function () {
    Company::factory()->create(['cnpj' => '11222333000181']);

    $this->actingAs(platformAdmin())->get('/admin')
        ->assertSee('class="whitespace-nowrap text-xs tabular-nums text-ink-muted">11.222.333/0001-81', false)
        ->assertSee('badge justify-self-start', false);
});
