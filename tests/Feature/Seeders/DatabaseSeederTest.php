<?php

use App\Models\Company;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;

beforeEach(fn () => config(['ehda.seed_password' => 'Password!123']));

it('seeds companies A and B with their users and a platform admin', function () {
    $this->seed(DatabaseSeeder::class);

    $a = Company::where('cnpj', DatabaseSeeder::COMPANY_A_CNPJ)->firstOrFail();
    $b = Company::where('cnpj', DatabaseSeeder::COMPANY_B_CNPJ)->firstOrFail();

    expect($a->legal_name)->toBe('Alvorada Comércio e Serviços Ltda')
        ->and(Company::count())->toBe(2)
        ->and(User::whereNotNull('company_id')->count())->toBe(5)
        ->and(User::where('company_id', $a->id)->where('active', false)->pluck('email')->all())->toBe(['inativo@empresa-a.test'])
        ->and(User::where('is_platform_admin', true)->pluck('email')->all())->toBe(['admin@ehda.test'])
        ->and(User::where('email', 'a1@empresa-a.test')->first()->isCompanyAdmin())->toBeTrue()
        ->and(User::where('email', 'b1@empresa-b.test')->first()->isCompanyAdmin())->toBeTrue();

    foreach ([$a, $b] as $company) {
        expect(Role::withoutGlobalScopes()->where('company_id', $company->id)->pluck('name')->sort()->values()->all())
            ->toBe(['Admin', 'Gestor', 'Operador']);
    }

    $this->post(route('login'), ['email' => 'a1@empresa-a.test', 'password' => 'Password!123'])
        ->assertRedirect(route('dashboard', absolute: false));
});

it('is idempotent', function () {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    expect(Company::count())->toBe(2)
        ->and(User::count())->toBe(6)
        ->and(Role::withoutGlobalScopes()->count())->toBe(6);
});

it('refuses to run in production', function () {
    app()->detectEnvironment(fn () => 'production');

    // Direto no seeder: "db:seed" em produção já pediria confirmação (--force) antes.
    expect(fn () => app(DatabaseSeeder::class)->setContainer(app())->__invoke())
        ->toThrow(RuntimeException::class, 'não roda em produção');
    expect(Company::count())->toBe(0);
});

it('generates a random password when SEED_PASSWORD is empty and shows it once', function () {
    config(['ehda.seed_password' => null]);

    $this->artisan('db:seed')->expectsOutputToContain('SEED_PASSWORD vazio')->assertSuccessful();

    $this->post(route('login'), ['email' => 'a1@empresa-a.test', 'password' => 'Password!123'])->assertSessionHasErrors('email');
    expect(User::count())->toBe(6);
});

it('refuses to run outside local and testing', function () {
    app()->detectEnvironment(fn () => 'staging');

    expect(fn () => app(DatabaseSeeder::class)->setContainer(app())->__invoke())
        ->toThrow(RuntimeException::class, 'local/testing');
});
