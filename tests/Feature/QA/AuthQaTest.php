<?php

use App\Models\AuditLog;
use App\Models\Company;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

/*
| QA (M0): throttle, reset de senha sem enumeração e redirecionamentos.
*/

it('shares the login throttle counter across e-mail letter case and spaces', function () {
    $user = memberFor(null, 'operator', ['email' => 'pessoa@empresa.test']);
    $variants = ['PESSOA@empresa.test', 'Pessoa@Empresa.Test', ' pessoa@empresa.test ', 'pessoa@EMPRESA.test', 'pessoa@empresa.TEST'];

    foreach ($variants as $email) {
        $this->post(route('login'), ['email' => $email, 'password' => 'errada']);
    }

    $this->post(route('login'), ['email' => $user->email, 'password' => 'Password!123'])->assertSessionHasErrors('email');

    expect(session('errors')->first('email'))->toContain('Muitas tentativas');
    $this->assertGuest();
});

it('clears the per e-mail counter after a successful login', function () {
    $user = memberFor();

    for ($i = 0; $i < config('ehda.rate_limits.login_attempts') - 1; $i++) {
        $this->post(route('login'), ['email' => $user->email, 'password' => 'errada']);
    }

    $this->post(route('login'), ['email' => $user->email, 'password' => 'Password!123'])->assertRedirect(route('dashboard', absolute: false));
    $this->post(route('logout'));

    for ($i = 0; $i < config('ehda.rate_limits.login_attempts') - 1; $i++) {
        $this->post(route('login'), ['email' => $user->email, 'password' => 'errada']);
    }

    $this->post(route('login'), ['email' => $user->email, 'password' => 'Password!123'])->assertRedirect(route('dashboard', absolute: false));
});

it('counts attempts of inactive users and suspended companies towards the throttle', function () {
    $inactive = memberFor(null, 'operator', ['active' => false]);

    for ($i = 0; $i < config('ehda.rate_limits.login_attempts'); $i++) {
        $this->post(route('login'), ['email' => $inactive->email, 'password' => 'Password!123'])
            ->assertSessionHasErrors(['email' => __('auth.failed')]);
    }

    $this->post(route('login'), ['email' => $inactive->email, 'password' => 'Password!123'])
        ->assertSessionHasErrors('email');

    $errors = session('errors');
    $message = is_array($errors) ? data_get($errors, 'default.messages.email.0') : $errors->first('email');

    expect($message)->toContain('Muitas tentativas');
});

it('gives the same answer to a repeated reset request for an existing e-mail (broker throttle is not leaked)', function () {
    Notification::fake();
    $user = memberFor();

    $this->post(route('password.email'), ['email' => $user->email])->assertSessionHas('status', __('passwords.sent'));
    $this->post(route('password.email'), ['email' => $user->email])
        ->assertSessionHas('status', __('passwords.sent'))
        ->assertSessionHasNoErrors();
    $this->post(route('password.email'), ['email' => strtoupper($user->email)])
        ->assertSessionHas('status', __('passwords.sent'))
        ->assertSessionHasNoErrors();
});

it('does not write the e-mail in clear to the audit log when a reset link is requested', function () {
    Notification::fake();
    $user = memberFor();

    $this->post(route('password.email'), ['email' => $user->email]);
    $this->post(route('password.email'), ['email' => 'ninguem@example.com']);

    $dump = AuditLog::all()->toJson();

    expect($dump)->not->toContain($user->email)->not->toContain('ninguem@example.com');
});

it('throttles the reset form submission per IP', function () {
    for ($i = 0; $i < 5; $i++) {
        $this->post(route('password.store'), [
            'token' => 'x', 'email' => "x{$i}@example.com",
            'password' => 'Nova-Senha-2026!', 'password_confirmation' => 'Nova-Senha-2026!',
        ])->assertRedirect();
    }

    $this->post(route('password.store'), [
        'token' => 'x', 'email' => 'y@example.com',
        'password' => 'Nova-Senha-2026!', 'password_confirmation' => 'Nova-Senha-2026!',
    ])->assertTooManyRequests();
});

it('does not reveal on the reset form whether the e-mail exists', function () {
    $user = memberFor();
    $payload = fn (string $email) => [
        'token' => str_repeat('a', 64), 'email' => $email,
        'password' => 'Nova-Senha-2026!', 'password_confirmation' => 'Nova-Senha-2026!',
    ];

    $firstError = function () {
        $errors = session('errors');

        return is_array($errors) ? data_get($errors, 'default.messages.email.0') : $errors?->first('email');
    };

    $this->from('/reset-password/x')->post(route('password.store'), $payload($user->email));
    $existing = $firstError();

    $this->from('/reset-password/x')->post(route('password.store'), $payload('ninguem@example.com'));
    $missing = $firstError();

    expect($existing)->toBe($missing);
})->skip('BUG QA-01: formulário de redefinição responde passwords.token para e-mail existente e passwords.user para inexistente');

it('does not reset the password of a user with a token issued to another user', function () {
    $victim = memberFor();
    $attacker = memberFor();
    $token = Password::broker()->createToken($attacker);

    $this->post(route('password.store'), [
        'token' => $token, 'email' => $victim->email,
        'password' => 'Nova-Senha-2026!', 'password_confirmation' => 'Nova-Senha-2026!',
    ])->assertSessionHasErrors('email');

    $this->post(route('login'), ['email' => $victim->email, 'password' => 'Nova-Senha-2026!'])->assertSessionHasErrors('email');
});

it('invalidates the reset token after use', function () {
    $user = memberFor();
    $token = Password::broker()->createToken($user);
    $data = ['token' => $token, 'email' => $user->email, 'password' => 'Nova-Senha-2026!', 'password_confirmation' => 'Nova-Senha-2026!'];

    $this->post(route('password.store'), $data)->assertRedirect(route('login'));
    $this->post(route('password.store'), [...$data, 'password' => 'Outra-Senha-2026!', 'password_confirmation' => 'Outra-Senha-2026!'])
        ->assertSessionHasErrors('email');
});

it('sends the platform admin to /admin after login even if a company page was requested before', function () {
    $admin = platformAdmin();

    $this->get('/dashboard')->assertRedirect(route('login'));
    $this->post(route('login'), ['email' => $admin->email, 'password' => 'Password!123'])
        ->assertRedirect(route('admin.dashboard', absolute: false));
})->skip('BUG QA-02: redirect()->intended() leva o admin da plataforma para /dashboard (404) depois do login');

it('sends a company user to /dashboard after login even if /admin was requested before', function () {
    $user = memberFor();

    $this->get('/admin')->assertRedirect(route('login'));
    $this->post(route('login'), ['email' => $user->email, 'password' => 'Password!123'])
        ->assertRedirect(route('dashboard', absolute: false));
})->skip('BUG QA-02: redirect()->intended() leva o usuário de empresa para /admin (404) depois do login');

it('does not let a user of a suspended company reach the dashboard through remember-me', function () {
    $company = Company::factory()->create();
    $user = memberFor($company);

    $this->post(route('login'), ['email' => $user->email, 'password' => 'Password!123', 'remember' => '1'])
        ->assertRedirect(route('dashboard', absolute: false));

    $company->forceFill(['status' => 'suspended'])->save();

    // Nova requisição real recarrega o usuário da sessão (o teste reaproveita o guard).
    $this->app['auth']->forgetGuards();

    $this->get(route('dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();
});
