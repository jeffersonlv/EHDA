<?php

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Subscription;
use App\Models\SubscriptionEvent;
use App\Services\Plans\PlanManager;
use App\Services\Plans\PlanService;

/*
| Encerramento pelo admin da plataforma: na hora, com motivo obrigatório, registrado no histórico e na auditoria.
*/

it('ends the plan now for the platform admin, moves the company to the basic plan and records the reason', function () {
    $company = Company::factory()->create();
    app(PlanManager::class)->createManual($company, 'gold');
    $platform = platformAdmin();

    $this->actingAs($platform)
        ->post(route('admin.companies.plan.cancel', $company), ['reason' => 'Pedido do cliente por e-mail'])
        ->assertRedirect(route('admin.companies.plan.edit', $company))
        ->assertSessionHasNoErrors();

    $event = SubscriptionEvent::query()->where('company_id', $company->getKey())->where('type', 'canceled')->latest('id')->first();

    expect(Subscription::ofCompany($company)->where('source', 'manual')->value('status'))->toBe('canceled')
        ->and(app(PlanService::class)->resolve($company)['plan'])->toBe('silver')
        ->and($event)->not->toBeNull()
        ->and($event->source)->toBe('platform')
        ->and($event->reason)->toBe('Pedido do cliente por e-mail')
        ->and($event->mrr_cents)->toBe(0)
        ->and(AuditLog::where('action', 'platform.plan_canceled')->where('subject_id', $company->getKey())->exists())->toBeTrue();
});

it('refuses to end the plan without a real reason and changes nothing', function (string $reason) {
    $company = Company::factory()->create();
    app(PlanManager::class)->createManual($company, 'gold');

    $this->actingAs(platformAdmin())
        ->post(route('admin.companies.plan.cancel', $company), ['reason' => $reason])
        ->assertSessionHasErrors('reason');

    expect(Subscription::ofCompany($company)->where('source', 'manual')->value('status'))->toBe('active')
        ->and(SubscriptionEvent::where('company_id', $company->getKey())->where('type', 'canceled')->exists())->toBeFalse();
})->with(['', '   ', 'ab']);

it('ends a plan that was already scheduled to cancel at the period end', function () {
    $company = Company::factory()->create();
    app(PlanManager::class)->createManual($company, 'gold');
    Subscription::ofCompany($company)->where('source', 'manual')->update(['cancel_at_period_end' => true]);

    $this->actingAs(platformAdmin())
        ->post(route('admin.companies.plan.cancel', $company), ['reason' => 'Encerrado pela plataforma'])
        ->assertSessionHasNoErrors();

    expect(Subscription::ofCompany($company)->where('source', 'manual')->value('status'))->toBe('canceled')
        ->and(Subscription::ofCompany($company)->where('source', 'manual')->value('cancel_at_period_end'))->toBeFalse();
});

it('does not touch another company when ending one plan', function () {
    $mine = Company::factory()->create();
    $other = Company::factory()->create();
    app(PlanManager::class)->createManual($mine, 'gold');
    app(PlanManager::class)->createManual($other, 'gold');

    $this->actingAs(platformAdmin())
        ->post(route('admin.companies.plan.cancel', $mine), ['reason' => 'Encerramento de teste'])
        ->assertSessionHasNoErrors();

    expect(Subscription::ofCompany($other)->where('source', 'manual')->value('status'))->toBe('active')
        ->and(app(PlanService::class)->resolve($other)['plan'])->toBe('gold');
});

it('refuses to end a plan of a company that pays through Stripe', function () {
    $company = Company::factory()->create();
    app(PlanManager::class)->createManual($company, 'gold');
    (new Subscription)->forceFill([
        'company_id' => $company->getKey(),
        'plan' => 'gold',
        'status' => 'active',
        'source' => 'stripe',
    ])->save();

    $this->actingAs(platformAdmin())
        ->post(route('admin.companies.plan.cancel', $company), ['reason' => 'Tentativa indevida'])
        ->assertSessionHasErrors('plan');

    expect(Subscription::ofCompany($company)->where('source', 'manual')->value('status'))->toBe('active');
});

it('refuses to end a company without an active manual plan', function () {
    $company = Company::factory()->create();

    $this->actingAs(platformAdmin())
        ->post(route('admin.companies.plan.cancel', $company), ['reason' => 'Sem plano manual'])
        ->assertSessionHasErrors('plan');
});

it('keeps the platform-only route closed to a company admin, even of the same company', function () {
    $company = Company::factory()->create();
    app(PlanManager::class)->createManual($company, 'gold');

    $this->actingAs(companyAdminFor($company))
        ->post(route('admin.companies.plan.cancel', $company), ['reason' => 'Tentativa do próprio cliente'])
        ->assertNotFound();

    expect(Subscription::ofCompany($company)->where('source', 'manual')->value('status'))->toBe('active');
});

it('shows the platform cancellation in the company plan history with its reason', function () {
    $company = Company::factory()->create();
    app(PlanManager::class)->createManual($company, 'gold');
    $platform = platformAdmin();

    $this->actingAs($platform)->post(route('admin.companies.plan.cancel', $company), ['reason' => 'Inadimplência acordada']);

    $this->actingAs($platform)
        ->get(route('admin.companies.plan.edit', $company))
        ->assertOk()
        ->assertSee('Encerrado pela plataforma')
        ->assertSee('Inadimplência acordada');
});
