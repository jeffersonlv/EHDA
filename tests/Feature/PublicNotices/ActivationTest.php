<?php

use App\Enums\Module;
use App\Enums\PermissionAction;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Role;
use App\Models\Subscription;
use App\Services\Addons\ModuleActivation;
use App\Services\Permissions\DefaultRoles;
use App\Support\Navigation;
use Illuminate\Support\Facades\DB;

/*
| Ativação do módulo "Licitações abertas" por empresa (ADR-0023, D1–D5, ADR-0003).
*/

function planOf(Company $company, string $plan): Company
{
    $subscription = new Subscription(['plan' => $plan, 'status' => 'active', 'source' => 'manual']);
    $subscription->company_id = $company->getKey();
    $subscription->save();

    return $company;
}

it('starts disabled for every company, on every plan', function () {
    $service = app(ModuleActivation::class);

    foreach (['silver', 'gold', 'diamond', 'ia'] as $plan) {
        $company = planOf(Company::factory()->create(), $plan);

        expect($service->isActive($company, 'public_notices'))->toBeFalse();
    }
});

it('activates only the chosen company and audits the change', function () {
    $service = app(ModuleActivation::class);
    $admin = platformAdmin();
    $a = Company::factory()->create();
    $b = Company::factory()->create();

    $service->set($a, 'public_notices', true, $admin);

    expect($service->isActive($a, 'public_notices'))->toBeTrue()
        ->and($service->isActive($b, 'public_notices'))->toBeFalse();

    $log = AuditLog::query()->where('action', 'module.activation.changed')->latest('id')->first();
    expect($log)->not->toBeNull()
        ->and($log->meta)->toMatchArray(['from' => false, 'to' => true]);

    $service->set($a, 'public_notices', false, $admin);
    expect($service->isActive($a, 'public_notices'))->toBeFalse();
});

it('shows the module as locked in the menu while it is disabled', function () {
    $service = app(ModuleActivation::class);
    $company = Company::factory()->create();
    $user = companyAdminFor($company);

    $locked = fn () => collect(app(Navigation::class)->locked($user))->pluck('label');

    expect($locked())->toContain(__('public_notices.nav.title'));

    $service->set($company, 'public_notices', true, platformAdmin());

    expect($locked())->not->toContain(__('public_notices.nav.title'));
});

it('gives Gestor and Operador only view on this module', function () {
    $presets = DefaultRoles::presets();

    expect(Module::PublicNotices->actions())->toBe([PermissionAction::View])
        ->and($presets[Role::KEY_OPERATOR][Module::PublicNotices->value])->toBe(['view'])
        ->and($presets[Role::KEY_MANAGER][Module::PublicNotices->value])->toBe(['view']);
});

it('prices the module as included for Diamond and IA, and as add-on otherwise', function () {
    $service = app(ModuleActivation::class);

    expect($service->pricing(planOf(Company::factory()->create(), 'diamond'), 'public_notices')['included'])->toBeTrue()
        ->and($service->pricing(planOf(Company::factory()->create(), 'gold'), 'public_notices')['label'])->toBe('Adicional de R$ 39/mês');
});

it('turns on required modules first and refuses to turn off a module others depend on', function () {
    config(['addons.modules.test_child' => [
        'label' => 'Teste dependente',
        'price_monthly' => 10,
        'included_plans' => [],
        'requires' => ['public_notices'],
    ]]);

    $service = app(ModuleActivation::class);
    $company = Company::factory()->create();
    $admin = platformAdmin();

    $service->set($company, 'test_child', true, $admin);

    expect($service->isActive($company, 'public_notices'))->toBeTrue()
        ->and($service->isActive($company, 'test_child'))->toBeTrue();

    expect(fn () => $service->set($company, 'public_notices', false, $admin))
        ->toThrow(DomainException::class);

    expect($service->isActive($company, 'public_notices'))->toBeTrue();

    $service->set($company, 'test_child', false, $admin);
    $service->set($company, 'public_notices', false, $admin);

    expect($service->isActive($company, 'public_notices'))->toBeFalse();
});

it('isolates activations of other modules and companies', function () {
    config(['addons.modules.other_module' => ['label' => 'Outro', 'price_monthly' => 5, 'included_plans' => [], 'requires' => []]]);

    $service = app(ModuleActivation::class);
    $a = Company::factory()->create();
    $b = Company::factory()->create();

    $service->set($a, 'public_notices', true, platformAdmin());

    expect($service->isActive($a, 'other_module'))->toBeFalse()
        ->and($service->isActive($b, 'public_notices'))->toBeFalse();
});

it('rejects an unknown module key on the admin route', function () {
    $company = Company::factory()->create();

    $this->actingAs(platformAdmin())
        ->post(route('admin.companies.plan.modules', [$company, 'nao_existe']), ['active' => 1])
        ->assertNotFound();
});

it('shows the menu item only when the module is active and the role can view it', function () {
    $service = app(ModuleActivation::class);
    $company = Company::factory()->create();
    $user = companyAdminFor($company);
    $label = __('public_notices.nav.title');
    $inMenu = fn () => collect(app(Navigation::class)->items($user))->pluck('route')->contains('public-notices.index');

    expect($inMenu())->toBeFalse();

    $service->set($company, 'public_notices', true, platformAdmin());

    expect($inMenu())->toBeTrue();
});

it('grants view on public notices to the system Gestor and Operador roles of existing companies', function () {
    $company = Company::factory()->create();
    $operator = Role::query()->withoutGlobalScope('company')
        ->where('company_id', $company->getKey())
        ->where('system_key', Role::KEY_OPERATOR)
        ->first();

    if ($operator === null) {
        $operator = new Role(['name' => 'Operador']);
        $operator->forceFill(['company_id' => $company->getKey(), 'system_key' => Role::KEY_OPERATOR, 'is_system_admin' => false])->save();
    }

    DB::table('role_permissions')->where('role_id', $operator->getKey())->where('module', 'public_notices')->delete();

    $migration = require base_path('database/migrations/2026_12_28_100002_grant_view_public_notices_to_system_roles.php');
    $migration->up();

    expect(DB::table('role_permissions')->where('role_id', $operator->getKey())->where('module', 'public_notices')->where('action', 'view')->exists())->toBeTrue();
});

it('shows the menu item to an operator whose role can view it, after the module is activated', function () {
    $company = Company::factory()->create();
    $operator = memberFor($company, Role::KEY_OPERATOR);
    $inMenu = fn () => collect(app(Navigation::class)->items($operator))->pluck('route')->contains('public-notices.index');

    app(ModuleActivation::class)->set($company, 'public_notices', true, platformAdmin());

    expect($inMenu())->toBeTrue();
});
