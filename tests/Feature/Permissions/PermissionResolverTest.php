<?php

use App\Enums\Module;
use App\Enums\PermissionAction as A;
use App\Enums\PermissionEffect;
use App\Models\Company;
use App\Models\Role;
use App\Models\User;
use App\Services\Addons\ModuleActivation;
use App\Services\Permissions\DefaultRoles;
use App\Services\Permissions\PermissionManager;
use App\Services\Permissions\PermissionResolver;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->company = Company::factory()->create();
    // The Kanban is an add-on, off until released; here every module must be reachable.
    app(ModuleActivation::class)->set($this->company, 'kanban', true, platformAdmin());
    $this->resolver = app(PermissionResolver::class);
    $this->manager = app(PermissionManager::class);
});

function customRole(Company $company, array $matrix): Role
{
    $role = app(PermissionManager::class)->createRole($company, 'Perfil '.uniqid());
    app(PermissionManager::class)->syncRolePermissions($role, $matrix);

    return $role->fresh();
}

it('grants exactly what the role has, per module and action', function (Module $module, A $action) {
    $role = customRole($this->company, [$module->value => [$action->value]]);
    $user = User::factory()->withRole($role)->create();

    foreach (Module::cases() as $m) {
        foreach ($m->actions() as $a) {
            $expected = $m === $module && ($a === $action || $a === A::View);

            expect($this->resolver->allows($user, $m, $a))->toBe($expected, "{$m->value}.{$a->value}");
        }
    }
})->with(function () {
    foreach (Module::cases() as $module) {
        foreach ($module->actions() as $action) {
            yield "{$module->value}.{$action->value}" => [$module, $action];
        }
    }
});

it('turns View on implicitly when any other action is granted', function () {
    $role = customRole($this->company, ['quotes' => ['export']]);
    $user = User::factory()->withRole($role)->create();

    expect($role->permissionMatrix())->toBe(['quotes' => ['view', 'export']])
        ->and($this->resolver->allows($user, Module::Quotes, A::View))->toBeTrue()
        ->and($this->resolver->allows($user, Module::Quotes, A::Create))->toBeFalse();
});

it('lets an individual allow override the role', function () {
    $user = memberFor($this->company, 'operator');
    expect($this->resolver->allows($user, Module::Tenders, A::Delete))->toBeFalse();

    $this->manager->setOverride($user, Module::Tenders, A::Delete, PermissionEffect::Allow);

    expect($this->resolver->allows($user, Module::Tenders, A::Delete))->toBeTrue()
        ->and($this->resolver->allows($user, Module::Suppliers, A::Delete))->toBeFalse();
});

it('lets an individual deny override the role', function () {
    $user = memberFor($this->company, 'manager');
    expect($this->resolver->allows($user, Module::Financials, A::Export))->toBeTrue();

    $this->manager->setOverride($user, Module::Financials, A::Export, PermissionEffect::Deny);

    expect($this->resolver->allows($user, Module::Financials, A::Export))->toBeFalse()
        ->and($this->resolver->allows($user, Module::Financials, A::View))->toBeTrue();
});

it('closes the whole module when View is explicitly denied', function () {
    $user = memberFor($this->company, 'manager');

    $this->manager->setOverride($user, Module::Tenders, A::View, PermissionEffect::Deny);

    foreach (Module::Tenders->actions() as $action) {
        expect($this->resolver->allows($user, Module::Tenders, $action))->toBeFalse();
    }
});

it('grants implicit View through an individual allow on another action', function () {
    $role = customRole($this->company, []);
    $user = User::factory()->withRole($role)->create();

    $this->manager->setOverride($user, Module::Documents, A::Create, PermissionEffect::Allow);

    expect($this->resolver->allows($user, Module::Documents, A::View))->toBeTrue();
});

it('returns to the role when the override is removed', function () {
    $user = memberFor($this->company, 'operator');
    $this->manager->setOverride($user, Module::Quotes, A::Delete, PermissionEffect::Allow);
    $this->manager->setOverride($user, Module::Quotes, A::Delete, null);

    expect($this->resolver->allows($user, Module::Quotes, A::Delete))->toBeFalse()
        ->and($user->permissionOverrides()->count())->toBe(0);
});

it('gives the system Admin everything and ignores overrides', function () {
    $admin = companyAdminFor($this->company);
    $this->manager->setOverride($admin, Module::Tenders, A::View, PermissionEffect::Deny);

    foreach (Module::cases() as $module) {
        foreach ($module->actions() as $action) {
            expect($this->resolver->allows($admin, $module, $action))->toBeTrue();
        }
    }
});

it('never grants actions that a module does not have', function () {
    $admin = companyAdminFor($this->company);

    expect($this->resolver->allows($admin, Module::Financials, A::Create))->toBeFalse()
        ->and($this->resolver->allows($admin, Module::Financials, A::Delete))->toBeFalse()
        ->and(fn () => $this->manager->setOverride(memberFor($this->company), Module::Financials, A::Update, PermissionEffect::Allow))
        ->toThrow(LogicException::class);
});

it('grants nothing to platform admins, inactive users or users of suspended companies', function () {
    $inactive = memberFor($this->company, 'manager', ['active' => false]);
    $suspended = memberFor(Company::factory()->suspended()->create(), 'admin');

    foreach ([platformAdmin(), $inactive, $suspended, null] as $user) {
        expect($this->resolver->allows($user, Module::Tenders, A::View))->toBeFalse();
    }
});

it('ships the default roles with the expected matrices', function () {
    $presets = DefaultRoles::presets();
    $manager = memberFor($this->company, 'manager');
    $operator = memberFor($this->company, 'operator');

    expect($this->resolver->matrix($manager))->toBe($presets['manager'])
        ->and($this->resolver->matrix($operator))->toBe($presets['operator'])
        ->and($this->resolver->allows($operator, Module::Financials, A::View))->toBeFalse()
        ->and($this->resolver->allows($operator, Module::Tenders, A::Delete))->toBeFalse()
        ->and($this->resolver->allows($operator, Module::Tenders, A::Export))->toBeFalse();
});

it('caches the effective matrix per request', function () {
    $user = memberFor($this->company, 'operator');
    $this->resolver->allows($user, Module::Tenders);

    DB::enableQueryLog();
    $this->resolver->allows($user, Module::Quotes, A::Create);
    $this->resolver->allows($user, Module::Documents, A::Update);

    expect(DB::getQueryLog())->toBeEmpty();
});

it('exposes module abilities through the Gate and the can middleware', function () {
    Route::get('/_test/tenders', fn () => 'ok')->middleware(['web', 'auth', 'company', 'can:tenders.delete']);

    $this->actingAs(memberFor($this->company, 'operator'))->get('/_test/tenders')->assertForbidden();
    $this->actingAs(memberFor($this->company, 'manager'))->get('/_test/tenders')->assertOk();
    $this->actingAs(companyAdminFor($this->company))->get('/_test/tenders')->assertOk();
});

it('renders @canModule blocks only for allowed users', function () {
    $view = "@canModule('financials')margens @endcanModule @canModule('tenders', 'create')criar @endcanModule";

    $this->actingAs(memberFor($this->company, 'operator'));
    expect(trim(Blade::render($view)))->toBe('criar');

    $this->actingAs(memberFor($this->company, 'manager'));
    expect(Blade::render($view))->toContain('margens')->toContain('criar');
});
