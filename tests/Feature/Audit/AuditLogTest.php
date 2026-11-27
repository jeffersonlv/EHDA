<?php

use App\Models\AuditLog;
use App\Models\Role;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\Password;

it('records login, failed login, logout and password reset with company_id and ip', function () {
    $user = memberFor();

    $this->post(route('login'), ['email' => $user->email, 'password' => 'errada']);
    $this->post(route('login'), ['email' => $user->email, 'password' => 'Password!123']);
    $this->post(route('logout'));

    $token = Password::broker()->createToken($user);
    $this->post(route('password.store'), [
        'token' => $token, 'email' => $user->email,
        'password' => 'Nova-Senha-2026!', 'password_confirmation' => 'Nova-Senha-2026!',
    ]);

    foreach (['auth.login', 'auth.logout', 'auth.password_reset'] as $action) {
        $log = AuditLog::where('action', $action)->firstOrFail();

        expect($log->company_id)->toBe($user->company_id)
            ->and($log->user_id)->toBe($user->id)
            ->and($log->ip)->toBe('127.0.0.1');
    }

    $failed = AuditLog::where('action', 'auth.login_failed')->firstOrFail();
    expect($failed->ip)->toBe('127.0.0.1')->and($failed->user_id)->toBeNull();
});

it('stores only a hash of the email on failed login', function () {
    $this->post(route('login'), ['email' => 'vitima@example.com', 'password' => 'segredo-123']);

    $log = AuditLog::where('action', 'auth.login_failed')->firstOrFail();
    $raw = json_encode($log->getAttributes());

    expect($log->meta['email_hash'])->toBe(hash('sha256', 'vitima@example.com'))
        ->and($raw)->not->toContain('vitima@example.com')
        ->and($raw)->not->toContain('segredo-123');
});

it('strips sensitive keys from meta', function () {
    $user = memberFor();
    $this->actingAs($user);

    $log = app(AuditLogger::class)->log('test.action', $user, [
        'password' => 'x', 'remember_token' => 'y', 'api_secret' => 'z', 'nested' => ['token' => 't', 'ok' => 1], 'module' => 'tenders',
    ]);

    expect($log->meta)->toBe(['nested' => ['ok' => 1], 'module' => 'tenders']);
});

it('records the company of the subject', function () {
    $user = memberFor();
    $role = Role::withoutGlobalScopes()->where('company_id', $user->company_id)->first();

    $log = AuditLog::record('x', $role);

    expect($log->company_id)->toBe($user->company_id);
});

it('anonymizes audit IPs older than 90 days', function () {
    $old = AuditLog::record('old');
    $old->forceFill(['created_at' => now()->subDays(91)])->save();
    $recent = AuditLog::record('recent');

    $this->artisan('ehda:anonymize-audit-ips')->assertSuccessful();

    expect($old->fresh()->ip)->toBeNull()
        ->and($recent->fresh()->ip)->toBe('127.0.0.1');
});
