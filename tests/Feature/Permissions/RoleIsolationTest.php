<?php

use App\Models\Company;
use App\Models\Role;
use App\Services\Permissions\PermissionManager;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->a = Company::factory()->create();
    $this->b = Company::factory()->create();
    $this->adminA = companyAdminFor($this->a);
    $this->roleB = roleOf($this->b, 'manager');

    Route::middleware(['web', 'auth', 'company'])->get('/_test/roles/{role}', function (Role $role) {
        Gate::authorize('view', $role);

        return $role->name;
    });
    Route::middleware(['web', 'auth', 'company'])->put('/_test/roles/{role}', function (Role $role) {
        Gate::authorize('update', $role);

        return 'ok';
    });
});

it('hides roles of other companies from the global scope', function () {
    $this->actingAs($this->adminA);

    expect(Role::query()->pluck('company_id')->unique()->all())->toBe([$this->a->id])
        ->and(Role::query()->count())->toBe(3)
        ->and(Role::query()->where('uuid', $this->roleB->uuid)->exists())->toBeFalse();
});

it('returns 404 for a role of another company', function (string $method) {
    $this->actingAs($this->adminA)->json($method, '/_test/roles/'.$this->roleB->uuid)->assertNotFound();
})->with(['GET', 'PUT']);

it('denies another company role at the policy level with 404', function () {
    $this->actingAs($this->adminA);

    expect(Gate::inspect('view', $this->roleB)->status())->toBe(404)
        ->and(Gate::inspect('update', $this->roleB)->status())->toBe(404)
        ->and(Gate::inspect('delete', $this->roleB)->status())->toBe(404);
});

it('lets only the company Admin manage roles (403 for others)', function () {
    $roleA = roleOf($this->a, 'operator');

    $this->actingAs(memberFor($this->a, 'manager'))->getJson('/_test/roles/'.$roleA->uuid)->assertForbidden();
    $this->actingAs($this->adminA)->getJson('/_test/roles/'.$roleA->uuid)->assertOk();
    $this->actingAs($this->adminA)->putJson('/_test/roles/'.roleOf($this->a, 'admin')->uuid)->assertForbidden();
    $this->actingAs($this->adminA)->putJson('/_test/roles/'.$roleA->uuid)->assertOk();

    expect(Gate::forUser($this->adminA)->allows('manage-company'))->toBeTrue()
        ->and(Gate::forUser(memberFor($this->a, 'manager'))->allows('manage-company'))->toBeFalse()
        ->and(Gate::forUser(platformAdmin())->allows('manage-company'))->toBeFalse();
});

it('never assigns a role of another company to a user', function () {
    $user = memberFor($this->a);

    expect(fn () => app(PermissionManager::class)->assignRole($user, $this->roleB))->toThrow(LogicException::class)
        ->and($user->fresh()->role_id)->toBe(roleOf($this->a, 'operator')->id);
});

it('refuses to create a role in another company while authenticated', function () {
    $this->actingAs($this->adminA);

    expect(fn () => app(PermissionManager::class)->createRole($this->b, 'Intruso'))->toThrow(LogicException::class)
        ->and(Role::withoutGlobalScopes()->where('name', 'Intruso')->exists())->toBeFalse();
});
