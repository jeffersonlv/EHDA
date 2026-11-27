<?php

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

it('creates a verified platform admin without company using a hidden password prompt', function () {
    $this->artisan('ehda:create-admin', ['email' => 'Admin@EHDA.test'])
        ->expectsQuestion('Senha do administrador', 'Senha-Muito-Forte-1')
        ->expectsQuestion('Repita a senha', 'Senha-Muito-Forte-1')
        ->assertSuccessful();

    $admin = User::where('email', 'admin@ehda.test')->firstOrFail();

    expect($admin->isPlatformAdmin())->toBeTrue()
        ->and($admin->company_id)->toBeNull()
        ->and($admin->role_id)->toBeNull()
        ->and($admin->email_verified_at)->not->toBeNull()
        ->and(Hash::check('Senha-Muito-Forte-1', $admin->password))->toBeTrue()
        ->and(AuditLog::where('action', 'platform.admin_created')->where('user_id', $admin->id)->exists())->toBeTrue();
});

it('rejects mismatched or short passwords', function () {
    $this->artisan('ehda:create-admin', ['email' => 'admin@ehda.test'])
        ->expectsQuestion('Senha do administrador', 'Senha-Muito-Forte-1')
        ->expectsQuestion('Repita a senha', 'Outra-Senha-Forte-2')
        ->assertFailed();

    $this->artisan('ehda:create-admin', ['email' => 'admin@ehda.test'])
        ->expectsQuestion('Senha do administrador', 'Curta-1')
        ->expectsQuestion('Repita a senha', 'Curta-1')
        ->assertFailed();

    expect(User::where('email', 'admin@ehda.test')->exists())->toBeFalse();
});

it('does not turn a company user into a platform admin', function () {
    $user = memberFor();

    $this->artisan('ehda:create-admin', ['email' => $user->email])
        ->expectsQuestion('Senha do administrador', 'Senha-Muito-Forte-1')
        ->expectsQuestion('Repita a senha', 'Senha-Muito-Forte-1')
        ->assertFailed();

    expect($user->fresh()->isPlatformAdmin())->toBeFalse()
        ->and($user->fresh()->company_id)->not->toBeNull();
});

it('requires the strong password rule of the system', function (string $weak) {
    $this->artisan('ehda:create-admin', ['email' => 'admin@ehda.test'])
        ->expectsQuestion('Senha do administrador', $weak)
        ->expectsQuestion('Repita a senha', $weak)
        ->assertFailed();

    expect(User::where('email', 'admin@ehda.test')->exists())->toBeFalse();
})->with(['só letras' => 'aaaaaaaaaaaa', 'sem símbolo' => 'SenhaForte2026x', 'sem maiúscula' => 'senha-forte-2026', 'curta' => 'Ab1!Ab1!Ab1']);

it('ends sessions and remember tokens when an existing admin changes the password', function () {
    config(['session.driver' => 'database']);
    $admin = platformAdmin();
    $admin->forceFill(['remember_token' => 'antigo', 'remember_issued_at' => now()])->saveQuietly();
    DB::table('sessions')->insert([
        'id' => 'sessao-admin', 'user_id' => $admin->id, 'ip_address' => '10.0.0.1', 'user_agent' => 'x',
        'payload' => base64_encode('a:0:{}'), 'last_activity' => time(),
    ]);

    $this->artisan('ehda:create-admin', ['email' => $admin->email])
        ->expectsQuestion('Senha do administrador', 'Senha-Muito-Forte-2')
        ->expectsQuestion('Repita a senha', 'Senha-Muito-Forte-2')
        ->assertSuccessful();

    expect(AuditLog::where('action', 'platform.admin_password_changed')->where('user_id', $admin->id)->exists())->toBeTrue()
        ->and(AuditLog::where('action', 'platform.admin_created')->exists())->toBeFalse()
        ->and($admin->fresh()->remember_token)->not->toBe('antigo')
        ->and(DB::table('sessions')->where('user_id', $admin->id)->exists())->toBeFalse();
});
