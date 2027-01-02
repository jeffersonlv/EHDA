<?php

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\TwoFactorCredential;
use App\Models\User;
use App\Services\Auth\PasswordManager;
use App\Services\TwoFactor\TwoFactorService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;

/*
| ADR-0029: login em duas etapas, opcional por usuário.
*/

function appCode(User $user): string
{
    $secret = TwoFactorCredential::query()->where('user_id', $user->id)->sole()->secret;

    return (new Google2FA)->oathTotp($secret, intdiv(now()->getTimestamp(), 30));
}

/**
 * @return list<string> os códigos de reserva
 */
function enableTwoFactor(User $user): array
{
    $service = app(TwoFactorService::class);
    $service->start($user);
    $codes = $service->confirm($user, appCode($user), 'sessao-atual');
    test()->travel(1)->minutes(); // o código usado para ativar não vale de novo

    return $codes;
}

function sendPassword(User $user, array $extra = [])
{
    return test()->post(route('login'), ['email' => $user->email, 'password' => 'Password!123'] + $extra);
}

function sendCode(string $code)
{
    return test()->post(route('two-factor.challenge.store'), ['code' => $code]);
}

it('keeps the password-only login for who did not enable it', function () {
    $user = memberFor();
    app(TwoFactorService::class)->start($user); // só começou a ativar

    sendPassword($user)->assertRedirect(route('dashboard', absolute: false));
    $this->assertAuthenticatedAs($user);
});

it('asks for the code after the password and only then logs in, keeping the intended page', function () {
    $user = memberFor();
    enableTwoFactor($user);

    $this->get('/dashboard?aba=1')->assertRedirect(route('login'));
    sendPassword($user)->assertRedirect(route('two-factor.challenge'));
    $this->assertGuest();
    $this->get('/dashboard')->assertRedirect(route('login'));
    $this->get(route('two-factor.challenge'))->assertOk()->assertSee('Estou sem o celular');
    expect(AuditLog::where('action', 'auth.login')->exists())->toBeFalse()
        ->and(AuditLog::where('action', 'auth.login_failed')->exists())->toBeFalse();

    sendCode('000000')->assertSessionHasErrors('code');
    $this->assertGuest();
    expect(AuditLog::where('action', 'auth.two_factor_failed')->where('user_id', $user->id)->exists())->toBeTrue();

    sendCode(appCode($user))->assertRedirect('/dashboard');
    $this->assertAuthenticatedAs($user);
    expect(AuditLog::where('action', 'auth.login')->count())->toBe(1)
        ->and($user->fresh()->last_login_at)->not->toBeNull();
});

it('protects the platform admin and the remember-me choice survives the code', function () {
    $admin = platformAdmin();
    enableTwoFactor($admin);

    $step = sendPassword($admin, ['remember' => '1'])->assertRedirect(route('two-factor.challenge'));
    $recaller = Auth::guard('web')->getRecallerName();
    expect($step->getCookie($recaller))->toBeNull();

    $response = sendCode(appCode($admin))->assertRedirect(route('admin.dashboard', absolute: false));
    expect($response->getCookie($recaller))->not->toBeNull()
        ->and($admin->fresh()->remember_issued_at)->not->toBeNull();
});

it('accepts each app code and each recovery code only once', function () {
    $user = memberFor();
    [$recovery] = enableTwoFactor($user);
    $service = app(TwoFactorService::class);
    $code = appCode($user);

    expect($service->accepts($user, $code))->toBeTrue()
        ->and($service->accepts($user, $code))->toBeFalse()
        ->and($service->accepts($user, strtoupper($recovery)))->toBeTrue()
        ->and($service->accepts($user, $recovery))->toBeFalse()
        ->and(TwoFactorCredential::activeFor($user)->recovery_codes)->toHaveCount(7);
});

it('limits the code attempts per user', function () {
    $user = memberFor();
    enableTwoFactor($user);
    sendPassword($user);

    foreach (range(1, 5) as $i) {
        sendCode('000000')->assertSessionHasErrors(['code' => __('two_factor.invalid_code')]);
    }

    sendCode(appCode($user))->assertSessionHasErrors(['code' => __('two_factor.too_many')]);
    $this->assertGuest();
});

it('drops the pending login when it expires or the account changes meanwhile', function (Closure $change) {
    $company = Company::factory()->create();
    companyAdminFor($company);
    $user = memberFor($company);
    enableTwoFactor($user);
    sendPassword($user);

    $change($user);

    sendCode('000000')->assertRedirect(route('login'));
    $this->assertGuest();
})->with([
    'tempo' => [fn (User $user) => test()->travel(11)->minutes()],
    'desativado' => [fn (User $user) => $user->forceFill(['active' => false])->save()],
    'senha trocada' => [fn (User $user) => app(PasswordManager::class)->clearTemporary($user, 'Outra!Senha123')],
    'fator retirado' => [fn (User $user) => app(TwoFactorService::class)->disable($user)],
]);

it('lets the user enable, see the recovery codes once and disable with the password', function () {
    $user = memberFor();
    $this->actingAs($user)->get(route('account.two-factor.show'))->assertOk()->assertSee('Ativar');

    $this->post(route('account.two-factor.store'), ['current_password' => 'errada'])->assertSessionHasErrors('current_password');
    $this->post(route('account.two-factor.store'), ['current_password' => 'Password!123'])->assertRedirect(route('account.two-factor.show'));

    $secret = TwoFactorCredential::pendingFor($user)->secret;
    $this->get(route('account.two-factor.show'))->assertSee($secret)->assertSee('data:image/svg+xml;base64,', false)
        ->assertHeader('Cache-Control', 'no-store, private');

    $this->post(route('account.two-factor.confirm'), ['code' => '000000'])->assertSessionHasErrors('code');
    $this->post(route('account.two-factor.confirm'), ['code' => appCode($user)])->assertSessionHas('status');

    $code = TwoFactorCredential::activeFor($user)->recovery_codes[0];
    $this->get(route('account.two-factor.show'))->assertSee($code)->assertDontSee($secret);
    $this->get(route('account.two-factor.show'))->assertDontSee($code)->assertSee('Restam 8 códigos de reserva.');

    $this->post(route('account.two-factor.recovery-codes'), ['current_password' => 'Password!123'])->assertSessionHas('status');
    expect(TwoFactorCredential::activeFor($user)->recovery_codes)->not->toContain($code);

    $this->delete(route('account.two-factor.destroy'), ['current_password' => 'errada'])->assertSessionHasErrors('current_password');
    expect(TwoFactorCredential::activeFor($user))->not->toBeNull();
    $this->delete(route('account.two-factor.destroy'), ['current_password' => 'Password!123'])->assertSessionHas('status');
    expect(TwoFactorCredential::activeFor($user))->toBeNull()
        ->and(AuditLog::where('action', 'like', 'users.two_factor_%')->orderBy('id')->pluck('action')->all())
        ->toBe(['users.two_factor_enabled', 'users.two_factor_codes_renewed', 'users.two_factor_disabled']);
});

it('stores the secret encrypted, never audits it and disconnects the other devices on enabling', function () {
    config(['session.driver' => 'database']);
    $user = memberFor();
    $token = $user->remember_token;
    foreach (['sessao-atual', 'outro-aparelho'] as $id) {
        DB::table('sessions')->insert(['id' => $id, 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
    }

    $codes = enableTwoFactor($user);
    $raw = DB::table('two_factor_credentials')->where('user_id', $user->id)->sole();

    expect($raw->secret)->not->toContain(TwoFactorCredential::activeFor($user)->secret)
        ->and($raw->recovery_codes)->not->toContain($codes[0])
        ->and(DB::table('sessions')->pluck('id')->all())->toBe(['sessao-atual'])
        ->and($user->fresh()->remember_token)->not->toBe($token);
});

it('does not replace an active code when starting again nor confirm an expired QR code', function () {
    $user = memberFor();
    enableTwoFactor($user);
    $service = app(TwoFactorService::class);
    $secret = TwoFactorCredential::activeFor($user)->secret;
    $service->start($user);
    expect(TwoFactorCredential::activeFor($user)->secret)->toBe($secret);

    $other = memberFor();
    $service->start($other);
    $this->travel(16)->minutes();
    expect($service->confirm($other, appCode($other), 'x'))->toBeNull();
});

it('lets the platform admin remove it for a user of any company', function () {
    $company = Company::factory()->create();
    $target = companyAdminFor($company);
    enableTwoFactor($target);
    $this->actingAs(platformAdmin());
    $url = route('admin.companies.users.two-factor.reset', [$company, $target]);

    $this->get(route('admin.companies.users.index', $company))->assertOk()->assertSee($url, false);
    $this->delete($url)->assertSessionHas('status');

    expect(TwoFactorCredential::activeFor($target))->toBeNull()
        ->and(AuditLog::where('action', 'users.two_factor_reset')->sole()->subject_id)->toBe($target->id);
    $this->get(route('admin.companies.users.index', $company))->assertDontSee($url, false);

    Auth::logout();
    sendPassword($target)->assertRedirect(route('dashboard', absolute: false));
});

it('lets the company admin remove it only inside the company, never from himself', function () {
    $company = Company::factory()->create();
    $admin = companyAdminFor($company);
    $operator = memberFor($company);
    $other = memberFor();
    foreach ([$admin, $operator, $other] as $user) {
        enableTwoFactor($user);
    }

    $this->actingAs($operator)->delete(route('settings.users.two-factor.reset', $admin))->assertForbidden();
    $this->actingAs($admin)->delete(route('settings.users.two-factor.reset', $other))->assertNotFound();
    $this->delete(route('settings.users.two-factor.reset', $admin))->assertSessionHas('error');
    $this->delete(route('settings.users.two-factor.reset', $operator))->assertSessionHas('status');

    expect(TwoFactorCredential::activeFor($other))->not->toBeNull()
        ->and(TwoFactorCredential::activeFor($admin))->not->toBeNull()
        ->and(TwoFactorCredential::activeFor($operator))->toBeNull();
});

it('has a console way out for the platform admin', function () {
    $admin = platformAdmin();
    enableTwoFactor($admin);

    $this->artisan('ehda:reset-two-factor', ['email' => $admin->email])->assertSuccessful();
    $this->artisan('ehda:reset-two-factor', ['email' => 'ninguem@example.com'])->assertFailed();

    expect(TwoFactorCredential::activeFor($admin))->toBeNull();
});
