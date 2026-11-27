<?php

use App\Enums\Module;
use App\Enums\PermissionAction as A;
use App\Enums\PermissionEffect;
use App\Models\Company;
use App\Models\Role;
use App\Models\User;
use App\Services\Permissions\PermissionManager;
use App\Services\Permissions\PermissionResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/*
| QA (M0): permissão efetiva (ADR-0012) em combinações não cobertas.
*/

beforeEach(function () {
    $this->company = Company::factory()->create();
    $this->resolver = app(PermissionResolver::class);
    $this->manager = app(PermissionManager::class);
    $this->role = Role::factory()->create(['company_id' => $this->company->id]);
    $this->user = User::factory()->withRole($this->role)->create();
});

it('keeps the module closed when View is denied even with an individual allow on another action (X4)', function () {
    $this->manager->setOverride($this->user, Module::Quotes, A::Create, PermissionEffect::Allow);
    $this->manager->setOverride($this->user, Module::Quotes, A::View, PermissionEffect::Deny);

    foreach (Module::Quotes->actions() as $action) {
        expect($this->resolver->allows($this->user, Module::Quotes, $action))->toBeFalse()
            ->and(Gate::forUser($this->user)->allows("quotes.{$action->value}"))->toBeFalse();
    }
});

it('derives View from a stored role action even if View was not stored (bypassing normalize)', function () {
    DB::table('role_permissions')->insert(['role_id' => $this->role->id, 'module' => 'suppliers', 'action' => 'export']);
    $user = User::query()->findOrFail($this->user->id);

    expect($this->resolver->allows($user, Module::Suppliers, A::View))->toBeTrue()
        ->and($this->resolver->allows($user, Module::Suppliers, A::Export))->toBeTrue()
        ->and($this->resolver->allows($user, Module::Suppliers, A::Delete))->toBeFalse();
});

it('ignores stored role permissions or overrides for actions the module does not have', function () {
    DB::table('role_permissions')->insert(['role_id' => $this->role->id, 'module' => 'financials', 'action' => 'delete']);
    DB::table('role_permissions')->insert(['role_id' => $this->role->id, 'module' => 'inexistente', 'action' => 'view']);
    $user = User::query()->findOrFail($this->user->id);

    expect($this->resolver->matrix($user))->toBe([]);
});

it('grants nothing to a user without role permissions and no overrides', function () {
    expect($this->resolver->matrix($this->user))->toBe([]);

    foreach (Module::cases() as $module) {
        expect(Gate::forUser($this->user)->allows("{$module->value}.view"))->toBeFalse();
    }
});

it('lets an individual deny on View of the system Admin be ignored, but denies Admin of a suspended company everything', function () {
    $admin = companyAdminFor($this->company);
    $this->manager->setOverride($admin, Module::Documents, A::View, PermissionEffect::Deny);

    expect($this->resolver->allows($admin, Module::Documents, A::View))->toBeTrue();

    $this->company->forceFill(['status' => 'suspended'])->save();
    $this->resolver->forget();
    $fresh = User::query()->findOrFail($admin->id);

    expect($this->resolver->matrix($fresh))->toBe([])
        ->and(Gate::forUser($fresh)->allows('manage-company'))->toBeFalse();
});

it('denies manage-company and every module to an inactive Admin', function () {
    $second = companyAdminFor($this->company);
    $admin = companyAdminFor($this->company);
    $this->manager->setActive($admin, false);
    $fresh = User::query()->findOrFail($admin->id);

    expect(Gate::forUser($fresh)->allows('manage-company'))->toBeFalse()
        ->and($this->resolver->matrix($fresh))->toBe([])
        ->and($second->fresh()->isCompanyAdmin())->toBeTrue();
});

it('denies every module ability to the platform admin through the Gate', function () {
    $platform = platformAdmin();

    foreach (Module::cases() as $module) {
        foreach ($module->actions() as $action) {
            expect(Gate::forUser($platform)->allows("{$module->value}.{$action->value}"))->toBeFalse();
        }
    }
});

it('reflects a role change in the same request after the manager forgets the cache', function () {
    $this->manager->syncRolePermissions($this->role, ['tenders' => ['view']]);
    $user = User::query()->findOrFail($this->user->id);

    expect($this->resolver->allows($user, Module::Tenders, A::View))->toBeTrue();

    $this->manager->syncRolePermissions($this->role, []);
    $user = User::query()->findOrFail($this->user->id);

    expect($this->resolver->allows($user, Module::Tenders, A::View))->toBeFalse();
});
