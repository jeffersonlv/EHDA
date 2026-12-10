<?php

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;

// A proteção contra CSRF de origem (Laravel 13) fica desligada nos testes; aqui ela volta a valer,
// como o ProductionHardeningTest faz, para reproduzir uma sessão expirada num envio de formulário.
beforeEach(function () {
    $middleware = new class(app(), app('encrypter')) extends PreventRequestForgery
    {
        protected function runningUnitTests()
        {
            return false;
        }
    };
    app()->instance(PreventRequestForgery::class, $middleware);
});

it('mostra o caminho para entrar de novo quando a sessão expira num formulário', function () {
    $user = memberFor();

    $this->actingAs($user)
        ->withHeaders(['Sec-Fetch-Site' => 'cross-site', 'referer' => route('products.create')])
        ->post(route('products.store'), [])
        ->assertStatus(419)
        ->assertSee('Página expirada')
        ->assertSee('Entrar de novo')
        ->assertSee('href="'.route('login').'"', false);
});

it('guarda a página de origem para voltar a ela depois de entrar', function () {
    $user = memberFor();

    $this->withHeaders(['Sec-Fetch-Site' => 'cross-site', 'referer' => route('products.create')])
        ->post(route('products.store'), [])
        ->assertStatus(419);

    $this->withHeaders(['Sec-Fetch-Site' => 'same-origin'])->post(route('login'), ['email' => $user->email, 'password' => 'Password!123'])
        ->assertRedirect(route('products.create', absolute: false));
});

it('ignora referer de outro site ao guardar a página de origem', function () {
    $user = memberFor();

    $this->withHeaders(['Sec-Fetch-Site' => 'cross-site', 'referer' => 'https://phishing.example/login'])
        ->post(route('products.store'), [])
        ->assertStatus(419);

    $this->withHeaders(['Sec-Fetch-Site' => 'same-origin'])->post(route('login'), ['email' => $user->email, 'password' => 'Password!123'])
        ->assertRedirect(route('dashboard', absolute: false));
});

it('mantém 419 em JSON, sem página de login', function () {
    $this->actingAs(memberFor())
        ->withHeaders(['Sec-Fetch-Site' => 'cross-site', 'Accept' => 'application/json'])
        ->postJson(route('products.store'), [])
        ->assertStatus(419)
        ->assertJsonMissing(['message' => 'Entrar de novo']);
});

it('avisa no login quando um envio chega sem sessão ativa', function () {
    // Token válido na sessão, mas sem usuário logado: o envio cai no redirecionamento de visitante.
    $this->withSession(['_token' => 'token-de-teste'])
        ->post(route('products.store'), ['_token' => 'token-de-teste'])
        ->assertRedirect(route('login'));

    $this->followingRedirects()
        ->get(route('login'))
        ->assertSee('Sua sessão expirou. Entre de novo para continuar.');
});

it('não mostra o aviso de sessão expirada para uma visita comum ao login', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertDontSee('Sua sessão expirou');
});
