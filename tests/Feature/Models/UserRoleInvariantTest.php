<?php

use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Eloquent\MassAssignmentException;

it('requires company_id to be null exactly for platform admins', function () {
    $company = Company::factory()->create();
    $role = roleOf($company, 'operator');

    // Admin da plataforma com empresa ou perfil.
    expect(fn () => User::factory()->platformAdmin()->create(['company_id' => $company->id]))->toThrow(LogicException::class)
        ->and(fn () => User::factory()->platformAdmin()->create(['role_id' => $role->id]))->toThrow(LogicException::class);

    // Usuário de empresa sem empresa ou sem perfil.
    expect(fn () => User::factory()->create(['company_id' => null, 'role_id' => null]))->toThrow(LogicException::class)
        ->and(fn () => User::factory()->create(['company_id' => $company->id, 'role_id' => null]))->toThrow(LogicException::class);

    expect(platformAdmin()->company_id)->toBeNull();
});

it('requires the role to belong to the same company as the user', function () {
    $a = Company::factory()->create();
    $b = Company::factory()->create();

    expect(fn () => User::factory()->create(['company_id' => $a->id, 'role_id' => roleOf($b, 'operator')->id]))
        ->toThrow(LogicException::class);
});

it('never mass assigns company_id, role or active', function () {
    $company = Company::factory()->create();

    expect((new User)->getFillable())->toBe(['name', 'email', 'password']);

    foreach (['company_id' => $company->id, 'role_id' => roleOf($company, 'admin')->id, 'is_platform_admin' => true, 'active' => false] as $key => $value) {
        expect(fn () => new User(['name' => 'X', 'email' => 'x@example.com', 'password' => 'x', $key => $value]))
            ->toThrow(MassAssignmentException::class);
    }
});

it('stores e-mails in lower case', function () {
    $user = memberFor(attributes: ['email' => '  Marina.Souza@Alvorada.TEST ']);

    expect($user->email)->toBe('marina.souza@alvorada.test');
});
