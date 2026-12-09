<?php

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Role;
use App\Models\User;
use App\Notifications\QueuedResetPassword;
use Illuminate\Support\Facades\Notification;

function createCompanyOptions(array $overrides = []): array
{
    return array_merge([
        '--name' => 'Alvorada Comércio e Serviços',
        '--legal-name' => 'Alvorada Comércio e Serviços Ltda',
        '--cnpj' => '11.222.333/0001-81',
        '--admin-email' => 'Marina@Alvorada.test',
        '--admin-name' => 'Marina Souza',
        '--plan' => 'gold',
    ], $overrides);
}

it('creates a company and its first user and queues a password reset link', function () {
    Notification::fake();

    $this->artisan('ehda:create-company', createCompanyOptions())->assertSuccessful();

    $company = Company::where('cnpj', '11222333000181')->firstOrFail();
    $user = User::where('email', 'marina@alvorada.test')->firstOrFail();
    $roles = Role::withoutGlobalScopes()->where('company_id', $company->id)->orderBy('id')->get();

    expect($company->timezone())->toBe('America/Sao_Paulo')
        ->and($roles->pluck('name')->all())->toBe(['Admin', 'Gestor', 'Operador'])
        ->and($roles->where('is_system_admin', true)->count())->toBe(1)
        ->and($user->company_id)->toBe($company->id)
        ->and($user->isCompanyAdmin())->toBeTrue()
        ->and($user->active)->toBeTrue()
        ->and(AuditLog::where('action', 'platform.company_created')->where('company_id', $company->id)->exists())->toBeTrue();

    Notification::assertSentTo($user, QueuedResetPassword::class);
});

it('asks for missing options interactively', function () {
    Notification::fake();

    $this->artisan('ehda:create-company', ['--name' => 'Boa Vista'])
        ->expectsQuestion('Razão social', 'Boa Vista Suprimentos Ltda')
        ->expectsQuestion('CNPJ', '45723174000110')
        ->expectsQuestion('E-mail do primeiro usuário', 'b1@empresa-b.test')
        ->expectsQuestion('Nome do primeiro usuário', 'Beatriz Rocha')
        ->expectsQuestion('Plano (silver, gold, diamond ou ia)', 'diamond')
        ->assertSuccessful();

    expect(Company::where('cnpj', '45723174000110')->exists())->toBeTrue();
});

it('rejects an invalid or duplicated CNPJ', function () {
    Notification::fake();

    $this->artisan('ehda:create-company', createCompanyOptions(['--cnpj' => '11.222.333/0001-82']))->assertFailed();
    expect(Company::count())->toBe(0);

    $this->artisan('ehda:create-company', createCompanyOptions())->assertSuccessful();
    $this->artisan('ehda:create-company', createCompanyOptions(['--admin-email' => 'outro@alvorada.test']))->assertFailed();

    expect(Company::count())->toBe(1)
        ->and(User::where('email', 'outro@alvorada.test')->exists())->toBeFalse();
});

it('accepts an alphanumeric CNPJ', function () {
    Notification::fake();

    $this->artisan('ehda:create-company', createCompanyOptions(['--cnpj' => '12.abc.345/01de-35']))->assertSuccessful();

    expect(Company::firstOrFail()->cnpj)->toBe('12ABC34501DE35')
        ->and(Company::firstOrFail()->formattedCnpj())->toBe('12.ABC.345/01DE-35');
});
