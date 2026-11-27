<?php

use App\Exceptions\LastAdminException;
use App\Exceptions\ProtectedRoleException;
use App\Models\Company;
use App\Models\Role;
use App\Services\Permissions\DefaultRoles;
use App\Services\Permissions\PermissionManager;

beforeEach(function () {
    $this->company = Company::factory()->create();
    $this->manager = app(PermissionManager::class);
    $this->admin = companyAdminFor($this->company);
});

it('does not deactivate the last active Admin', function () {
    expect(fn () => $this->manager->setActive($this->admin, false))->toThrow(LastAdminException::class)
        ->and($this->admin->fresh()->active)->toBeTrue();
});

it('does not demote the last active Admin', function () {
    expect(fn () => $this->manager->assignRole($this->admin, roleOf($this->company, 'manager')))->toThrow(LastAdminException::class)
        ->and($this->admin->fresh()->isCompanyAdmin())->toBeTrue();
});

it('does not delete the last active Admin', function () {
    expect(fn () => $this->manager->deleteUser($this->admin))->toThrow(LastAdminException::class)
        ->and($this->admin->fresh())->not->toBeNull();
});

it('is enforced on the model even outside the PermissionManager', function () {
    $this->admin->active = false;

    expect(fn () => $this->admin->save())->toThrow(LastAdminException::class);
});

it('allows changes when another active Admin exists', function () {
    $second = companyAdminFor($this->company);

    $this->manager->assignRole($this->admin, roleOf($this->company, 'operator'));
    expect($this->admin->fresh()->isCompanyAdmin())->toBeFalse();

    expect(fn () => $this->manager->setActive($second, false))->toThrow(LastAdminException::class);
});

it('does not count inactive Admins or Admins of other companies', function () {
    companyAdminFor($this->company, ['active' => false]);
    companyAdminFor(Company::factory()->create());

    expect(fn () => $this->manager->setActive($this->admin, false))->toThrow(LastAdminException::class);
});

it('lets non-admin users be changed freely', function () {
    $operator = memberFor($this->company);

    $this->manager->setActive($operator, false);
    $this->manager->deleteUser(memberFor($this->company));

    expect($operator->fresh()->active)->toBeFalse();
});

it('keeps the system Admin role read-only', function () {
    $role = roleOf($this->company, 'admin');

    expect(fn () => $this->manager->updateRole($role, 'Chefe'))->toThrow(ProtectedRoleException::class)
        ->and(fn () => $this->manager->deleteRole($role))->toThrow(ProtectedRoleException::class)
        ->and(fn () => $this->manager->syncRolePermissions($role, []))->toThrow(ProtectedRoleException::class)
        ->and($role->fresh()->name)->toBe('Admin');
});

it('does not turn a regular role into a system Admin nor create a second one', function () {
    $role = roleOf($this->company, 'manager');
    $role->is_system_admin = true;

    expect(fn () => $role->save())->toThrow(ProtectedRoleException::class);

    $extra = new Role(['name' => 'Outro Admin']);
    $extra->company_id = $this->company->id;
    $extra->is_system_admin = true;

    expect(fn () => $extra->save())->toThrow(ProtectedRoleException::class);
});

it('does not delete a role that still has users', function () {
    memberFor($this->company, 'operator');

    expect(fn () => $this->manager->deleteRole(roleOf($this->company, 'operator')))->toThrow(ProtectedRoleException::class);
});

it('lets the default Gestor and Operador roles be edited', function () {
    $role = roleOf($this->company, 'operator');

    $this->manager->updateRole($role, 'Operador de campo');
    $this->manager->syncRolePermissions($role, ['tenders' => ['view']]);

    expect($role->fresh()->name)->toBe('Operador de campo')
        ->and($role->fresh()->load('permissions')->permissionMatrix())->toBe(['tenders' => ['view']]);
});

it('identifies default roles by a stable key that cannot be changed', function () {
    $role = roleOf($this->company, 'operator');

    expect($role->system_key)->toBe('operator')
        ->and(roleOf($this->company, 'admin')->system_key)->toBe('admin')
        ->and(roleOf($this->company, 'manager')->system_key)->toBe('manager');

    $role->system_key = 'manager';
    expect(fn () => $role->save())->toThrow(ProtectedRoleException::class);

    $this->manager->updateRole($role->fresh(), 'Equipe de campo');
    app(DefaultRoles::class)->ensureFor($this->company);

    expect(Role::withoutGlobalScopes()->where('company_id', $this->company->id)->count())->toBe(3)
        ->and(roleOf($this->company, 'operator')->name)->toBe('Equipe de campo');
});

it('keeps system_key out of mass assignment', function () {
    expect((new Role)->getFillable())->toBe(['name', 'description']);
});
