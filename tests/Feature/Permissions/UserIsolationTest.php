<?php

use App\Enums\Module;
use App\Enums\PermissionAction;
use App\Enums\PermissionEffect;
use App\Exceptions\CrossCompanyException;
use App\Models\Company;
use App\Models\User;
use App\Services\Permissions\PermissionManager;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

/*
| SEC-04: usuários e perfis de outra empresa (rotas do M6 com {user}, PermissionManager).
*/

beforeEach(function () {
    $this->a = Company::factory()->create();
    $this->b = Company::factory()->create();
    $this->adminA = companyAdminFor($this->a);
    $this->userA = memberFor($this->a);
    $this->userB = memberFor($this->b);

    Route::middleware(['web', 'auth', 'company'])->put('/_test/users/{user}', function (User $user) {
        Gate::authorize('update', $user);
        app(PermissionManager::class)->setActive($user, false);

        return 'ok';
    });
});

it('resolves {user} only inside the company of the authenticated user', function () {
    $this->actingAs($this->adminA)->putJson('/_test/users/'.$this->userB->uuid)->assertNotFound();
    expect($this->userB->fresh()->active)->toBeTrue();

    $this->actingAs($this->adminA)->putJson('/_test/users/'.$this->userA->uuid)->assertOk();
    expect($this->userA->fresh()->active)->toBeFalse();
});

it('answers 403 to a non-admin of the same company and 404 across companies in UserPolicy', function () {
    $this->actingAs(memberFor($this->a, 'manager'))->putJson('/_test/users/'.$this->userA->uuid)->assertForbidden();

    $this->actingAs($this->adminA);
    expect(Gate::inspect('update', $this->userB)->status())->toBe(404)
        ->and(Gate::inspect('view', $this->userB)->status())->toBe(404)
        ->and(Gate::inspect('delete', $this->userB)->status())->toBe(404)
        ->and(Gate::inspect('view', $this->userA)->allowed())->toBeTrue();
});

it('refuses every PermissionManager action on another company', function (Closure $action) {
    $this->actingAs($this->adminA);

    expect(fn () => $action(app(PermissionManager::class), $this))->toThrow(CrossCompanyException::class);
    expect($this->userB->fresh()->active)->toBeTrue()
        ->and($this->userB->permissionOverrides()->count())->toBe(0);
})->with([
    'setOverride' => fn ($m, $t) => $m->setOverride($t->userB, Module::Tenders, PermissionAction::Delete, PermissionEffect::Allow),
    'setActive' => fn ($m, $t) => $m->setActive($t->userB, false),
    'deleteUser' => fn ($m, $t) => $m->deleteUser($t->userB),
    'assignRole (user)' => fn ($m, $t) => $m->assignRole($t->userB, roleOf($t->b, 'manager')),
    'assignRole (role)' => fn ($m, $t) => $m->assignRole($t->userA, roleOf($t->b, 'manager')),
    'syncRolePermissions' => fn ($m, $t) => $m->syncRolePermissions(roleOf($t->b, 'operator'), []),
    'createRole' => fn ($m, $t) => $m->createRole($t->b, 'Intruso'),
    'updateRole' => fn ($m, $t) => $m->updateRole(roleOf($t->b, 'operator'), 'Intruso'),
    'deleteRole' => fn ($m, $t) => $m->deleteRole(roleOf($t->b, 'operator')),
]);

it('refuses PermissionManager actions by the platform admin', function () {
    $this->actingAs(platformAdmin());

    expect(fn () => app(PermissionManager::class)->setActive($this->userB, false))->toThrow(CrossCompanyException::class);
});

it('renders a cross-company attempt as 404', function () {
    Route::middleware(['web', 'auth', 'company'])->post('/_test/cross', function () {
        app(PermissionManager::class)->setActive(User::query()->where('company_id', test()->b->id)->firstOrFail(), false);
    });

    $this->actingAs($this->adminA)->postJson('/_test/cross')->assertNotFound();
});
