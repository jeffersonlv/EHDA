<?php

use App\Models\Company;

it('redirects guests to login', function () {
    $this->get('/dashboard')->assertRedirect(route('login'));
    $this->get('/admin')->assertRedirect(route('login'));
    $this->get('/')->assertRedirect(route('login'));
});

it('returns 404 on the company area for the platform admin', function () {
    $this->actingAs(platformAdmin())->get('/dashboard')->assertNotFound();
});

it('lets company users open the dashboard', function () {
    $this->actingAs(memberFor())->get('/dashboard')
        ->assertOk()
        ->assertSee('Dashboard')
        ->assertSee('Sessões nos próximos 7 dias')
        ->assertSee('Nada precisa da sua atenção agora.');
});

it('keeps the empty state for a company user with no View in any source module', function () {
    $company = Company::factory()->create();

    $this->actingAs(userWithPermissions($company, ['suppliers' => ['view']]))->get('/dashboard')
        ->assertOk()->assertSee('Tudo pronto para começar')->assertDontSee('Nada precisa da sua atenção agora.');
});

it('sends authenticated users from / to their home', function () {
    $this->actingAs(memberFor())->get('/')->assertRedirect(route('dashboard', absolute: false));
    $this->actingAs(platformAdmin())->get('/')->assertRedirect(route('admin.dashboard', absolute: false));
});

it('shows the date of today in the company time zone', function () {
    $this->travelTo(now('UTC')->setDate(2026, 11, 25)->setTime(1, 30));
    $user = memberFor();

    // 01:30 UTC de 25/11 ainda é 24/11 em São Paulo (UTC−3).
    $this->actingAs($user)->get('/dashboard')->assertSee('Terça-feira, 24 de novembro de 2026');
});
