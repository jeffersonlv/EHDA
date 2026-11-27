<?php

use App\Exceptions\LastAdminException;
use App\Exceptions\ProtectedRoleException;
use App\Models\Company;
use App\Models\User;
use App\Services\Permissions\PermissionManager;

/*
| QA (M0): último Admin ativo protegido em todos os caminhos (ADR-0012).
*/

beforeEach(function () {
    $this->company = Company::factory()->create();
    $this->admin = companyAdminFor($this->company);
});

it('does not delete the last active Admin directly through Eloquent', function () {
    expect(fn () => $this->admin->delete())->toThrow(LastAdminException::class)
        ->and(User::query()->whereKey($this->admin->id)->exists())->toBeTrue();
});

it('does not move the last active Admin to another company', function () {
    $other = Company::factory()->create();
    $this->admin->company_id = $other->id;
    $this->admin->role_id = roleOf($other, 'admin')->id;

    expect(fn () => $this->admin->save())->toThrow(LastAdminException::class)
        ->and($this->admin->fresh()->company_id)->toBe($this->company->id);
});

it('does not turn the last active Admin into a platform admin', function () {
    $this->admin->forceFill(['is_platform_admin' => true, 'company_id' => null, 'role_id' => null]);

    expect(fn () => $this->admin->save())->toThrow(LastAdminException::class)
        ->and($this->admin->fresh()->isCompanyAdmin())->toBeTrue();
});

it('does not delete the system Admin role, even through Eloquent', function () {
    $role = roleOf($this->company, 'admin');

    expect(fn () => $role->delete())->toThrow(ProtectedRoleException::class)
        ->and($role->fresh())->not->toBeNull()
        ->and($this->admin->fresh()->isCompanyAdmin())->toBeTrue();
});

it('does not empty the permissions of the system Admin role', function () {
    $role = roleOf($this->company, 'admin');

    expect(fn () => app(PermissionManager::class)->syncRolePermissions($role, []))->toThrow(ProtectedRoleException::class)
        ->and(fn () => $role->forceFill(['name' => 'Outro'])->save())->toThrow(ProtectedRoleException::class);
});

it('blocks the second-to-last step: two Admins, demote one, the other becomes protected', function () {
    $second = companyAdminFor($this->company);
    $manager = app(PermissionManager::class);

    $manager->setActive($second, false);

    expect(fn () => $manager->assignRole($this->admin, roleOf($this->company, 'operator')))->toThrow(LastAdminException::class)
        ->and(fn () => $manager->deleteUser($this->admin))->toThrow(LastAdminException::class);

    // Reativar o segundo libera o primeiro de novo.
    $manager->setActive($second, true);
    $manager->assignRole($this->admin, roleOf($this->company, 'operator'));

    expect($this->admin->fresh()->isCompanyAdmin())->toBeFalse()
        ->and($second->fresh()->isCompanyAdmin())->toBeTrue();
});

it('allows editing other attributes of the last Admin', function () {
    $this->admin->name = 'Novo Nome';
    $this->admin->save();

    expect($this->admin->fresh()->name)->toBe('Novo Nome');
});

it('lets an inactive Admin be deleted when an active one remains', function () {
    $inactive = companyAdminFor($this->company, ['active' => false]);

    app(PermissionManager::class)->deleteUser($inactive);

    expect(User::query()->whereKey($inactive->id)->exists())->toBeFalse();
});
