<?php

use App\Models\AuditLog;
use App\Models\Company;
use App\Services\Permissions\PermissionManager;
use Illuminate\Support\Facades\Auth;

it('renders the login page in pt_BR', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertSee('<html lang="pt-BR">', false)
        ->assertSee('Entrar')
        ->assertSee('Use o e-mail cadastrado pela sua empresa.')
        ->assertSee('Manter conectado')
        ->assertSee('Esqueci minha senha')
        ->assertSee('Não tem acesso? Peça ao administrador da sua empresa para enviar um convite.');
});

it('logs in with valid credentials and redirects company users to the dashboard', function () {
    $user = memberFor();

    $this->post(route('login'), ['email' => $user->email, 'password' => 'Password!123'])
        ->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticatedAs($user);
});

it('accepts the e-mail in any letter case', function () {
    $user = memberFor(attributes: ['email' => 'marina@alvorada.test']);

    $this->post(route('login'), ['email' => '  MARINA@Alvorada.test ', 'password' => 'Password!123'])
        ->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticatedAs($user);
});

it('redirects the platform admin to the admin area after login', function () {
    $admin = platformAdmin(['password' => 'Str0ng!Passw0rd']);

    $this->post(route('login'), ['email' => $admin->email, 'password' => 'Str0ng!Passw0rd'])
        ->assertRedirect(route('admin.dashboard', absolute: false));

    $this->followingRedirects()->get(route('admin.dashboard'))->assertOk();
});

it('regenerates the session id on login', function () {
    $user = memberFor();
    $this->get(route('login'));
    $before = session()->getId();

    $this->post(route('login'), ['email' => $user->email, 'password' => 'Password!123']);

    expect(session()->getId())->not->toBe($before);
});

it('updates last_login_at on login', function () {
    $user = memberFor();
    expect($user->last_login_at)->toBeNull();

    $this->post(route('login'), ['email' => $user->email, 'password' => 'Password!123']);

    expect($user->fresh()->last_login_at)->not->toBeNull();
});

it('rejects invalid credentials with a generic message', function () {
    $user = memberFor();

    $this->post(route('login'), ['email' => $user->email, 'password' => 'errada'])
        ->assertSessionHasErrors(['email' => 'E-mail ou senha incorretos.']);

    $this->post(route('login'), ['email' => 'ninguem@example.com', 'password' => 'errada'])
        ->assertSessionHasErrors(['email' => 'E-mail ou senha incorretos.']);

    $this->assertGuest();
});

it('rejects inactive users with the same generic message', function () {
    $user = memberFor(attributes: ['active' => false]);

    $this->post(route('login'), ['email' => $user->email, 'password' => 'Password!123'])
        ->assertSessionHasErrors(['email' => 'E-mail ou senha incorretos.']);

    $this->assertGuest();
});

it('rejects users of a suspended company with the same generic message and audits it', function () {
    $user = memberFor(Company::factory()->suspended()->create());

    $this->post(route('login'), ['email' => $user->email, 'password' => 'Password!123'])
        ->assertSessionHasErrors(['email' => 'E-mail ou senha incorretos.']);

    $this->assertGuest();
    expect(AuditLog::where('action', 'auth.login_failed')->first()->meta)->toMatchArray(['reason' => 'company_suspended']);
});

it('throttles login attempts per email and IP', function () {
    $user = memberFor();

    for ($i = 0; $i < config('ehda.rate_limits.login_attempts'); $i++) {
        $this->post(route('login'), ['email' => $user->email, 'password' => 'errada']);
    }

    // Mesmo com a senha certa, fica bloqueado até o prazo passar.
    $this->post(route('login'), ['email' => $user->email, 'password' => 'Password!123'])
        ->assertSessionHasErrors('email');

    expect(session('errors')->first('email'))->toContain('Muitas tentativas');
    $this->assertGuest();
});

it('throttles login attempts per IP across different emails', function () {
    for ($i = 0; $i < 20; $i++) {
        $this->post(route('login'), ['email' => "x{$i}@example.com", 'password' => ''])->assertSessionHasErrors();
    }

    $this->post(route('login'), ['email' => 'outro@example.com', 'password' => ''])->assertTooManyRequests();
});

it('logs out, invalidates the session and regenerates the CSRF token', function () {
    $user = memberFor();
    $this->actingAs($user)->get(route('dashboard'));
    $token = session()->token();
    $sessionId = session()->getId();

    $this->post(route('logout'))->assertRedirect(route('login'));

    $this->assertGuest();
    expect(session()->token())->not->toBe($token)
        ->and(session()->getId())->not->toBe($sessionId);
});

it('only accepts logout via POST', function () {
    $this->actingAs(memberFor())->get('/logout')->assertStatus(405);

    $this->assertAuthenticated();
});

it('redirects authenticated users away from guest pages', function () {
    $user = memberFor();

    $this->actingAs($user)->get(route('login'))->assertRedirect(route('dashboard', absolute: false));
    $this->actingAs($user)->get(route('password.request'))->assertRedirect(route('dashboard', absolute: false));
    $this->actingAs(platformAdmin())->get(route('login'))->assertRedirect(route('admin.dashboard', absolute: false));
});

it('ends the session of a user deactivated while logged in', function () {
    $company = Company::factory()->create();
    companyAdminFor($company);
    $user = memberFor($company);

    $this->actingAs($user)->get(route('dashboard'))->assertOk();

    app(PermissionManager::class)->setActive($user, false);

    $this->get(route('dashboard'))
        ->assertRedirect(route('login'))
        ->assertSessionHas('error', __('app.inactive_session'));

    $this->assertGuest();
    expect(AuditLog::where('action', 'auth.inactive_session_ended')->where('user_id', $user->id)->exists())->toBeTrue();
});

it('ends the session when the company is suspended while logged in', function () {
    $company = Company::factory()->create();
    $user = memberFor($company);

    $this->actingAs($user)->get(route('dashboard'))->assertOk();

    $company->forceFill(['status' => 'suspended'])->save();
    $user->unsetRelation('company');

    $this->get(route('dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();
});

it('keeps the remember-me cookie for at most 30 days', function () {
    $user = memberFor();

    $response = $this->post(route('login'), ['email' => $user->email, 'password' => 'Password!123', 'remember' => '1']);

    $cookie = collect($response->headers->getCookies())->first(fn ($c) => str_starts_with($c->getName(), 'remember_web_'));

    expect($cookie)->not->toBeNull()
        ->and($cookie->getExpiresTime())->toBeLessThanOrEqual(now()->addDays(30)->addMinute()->getTimestamp())
        ->and($cookie->getExpiresTime())->toBeGreaterThan(now()->addDays(29)->getTimestamp());
});

it('keeps honouring the remember-me cookie within 30 days and rotates the token on each login', function () {
    $user = memberFor();
    $old = $user->remember_token;

    $login = $this->post(route('login'), ['email' => $user->email, 'password' => 'Password!123', 'remember' => '1']);
    $recaller = Auth::guard('web')->getRecallerName();
    $cookie = $login->getCookie($recaller)->getValue();

    expect($user->fresh()->remember_issued_at)->not->toBeNull()
        ->and($user->fresh()->remember_token)->not->toBe($old);

    session()->flush();
    Auth::forgetGuards();
    $this->travel(29)->days();

    $this->withCookie($recaller, $cookie)->get('/dashboard')->assertOk();
});

it('refuses a remember-me token without issue date', function () {
    $user = memberFor();
    $user->forceFill(['remember_token' => 'token-antigo-sem-data'])->saveQuietly();
    $recaller = Auth::guard('web')->getRecallerName();

    $this->withCookie($recaller, $user->id.'|token-antigo-sem-data|'.$user->password)->get('/dashboard')->assertRedirect(route('login'));
    expect(AuditLog::where('action', 'auth.remember_expired')->exists())->toBeTrue();
});

it('keeps the intended page when it belongs to the user area', function () {
    $user = memberFor();

    $this->get('/dashboard?aba=1')->assertRedirect(route('login'));
    $this->post(route('login'), ['email' => $user->email, 'password' => 'Password!123'])->assertRedirect('/dashboard?aba=1');

    $this->post(route('logout'));
    $admin = platformAdmin();
    $this->get('/admin?page=2');
    $this->post(route('login'), ['email' => $admin->email, 'password' => 'Password!123'])->assertRedirect('/admin?page=2');
});

it('never redirects to another host after login', function () {
    $user = memberFor();

    $this->withSession(['url.intended' => 'https://evil.example/dashboard'])
        ->post(route('login'), ['email' => $user->email, 'password' => 'Password!123'])
        ->assertRedirect(route('dashboard', absolute: false));
});
