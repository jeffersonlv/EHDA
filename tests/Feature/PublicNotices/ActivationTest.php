<?php

use App\Enums\Module;
use App\Enums\PermissionAction;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Role;
use App\Models\Subscription;
use App\Services\Permissions\DefaultRoles;
use App\Services\PublicNotices\PublicNoticeActivation;
use App\Support\Navigation;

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
    $service = app(PublicNoticeActivation::class);

    foreach (['silver', 'gold', 'diamond', 'ia'] as $plan) {
        $company = planOf(Company::factory()->create(), $plan);

        expect($service->isActiveFor($company))->toBeFalse();
    }
});

it('activates only the chosen company and audits the change', function () {
    $service = app(PublicNoticeActivation::class);
    $admin = platformAdmin();
    $a = Company::factory()->create();
    $b = Company::factory()->create();

    $service->set($a, true, $admin);

    expect($service->isActiveFor($a))->toBeTrue()
        ->and($service->isActiveFor($b))->toBeFalse();

    $log = AuditLog::query()->where('action', 'public_notices.activation.changed')->latest('id')->first();
    expect($log)->not->toBeNull()
        ->and($log->meta)->toMatchArray(['from' => false, 'to' => true]);

    $service->set($a, false, $admin);
    expect($service->isActiveFor($a))->toBeFalse();
});

it('shows the module as locked in the menu while it is disabled', function () {
    $service = app(PublicNoticeActivation::class);
    $company = Company::factory()->create();
    $user = companyAdminFor($company);

    $locked = fn () => collect(app(Navigation::class)->locked($user))->pluck('label');

    expect($locked())->toContain(__('public_notices.nav.title'));

    $service->set($company, true, platformAdmin());

    expect($locked())->not->toContain(__('public_notices.nav.title'));
});

it('gives Gestor and Operador only view on this module', function () {
    $presets = DefaultRoles::presets();

    expect(Module::PublicNotices->actions())->toBe([PermissionAction::View])
        ->and($presets[Role::KEY_OPERATOR][Module::PublicNotices->value])->toBe(['view'])
        ->and($presets[Role::KEY_MANAGER][Module::PublicNotices->value])->toBe(['view']);
});

it('prices the module as included for Diamond and IA, and as add-on otherwise', function () {
    $service = app(PublicNoticeActivation::class);

    expect($service->pricing(planOf(Company::factory()->create(), 'diamond'))['included'])->toBeTrue()
        ->and($service->pricing(planOf(Company::factory()->create(), 'gold'))['label'])->toBe('Adicional de R$ 39/mês');
});
