<?php

use App\Models\AuditLog;
use App\Models\User;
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
