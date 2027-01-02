<?php

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Document;
use App\Services\Addons\ModuleActivation;
use App\Services\Permissions\PermissionResolver;
use Database\Factories\CompanyFactory;

/*
| Módulos de base liberados por empresa (ADR-0027).
*/

const BASE_MODULES = ['quotes' => 'quotes.index', 'calculator' => 'price-simulations.index', 'documents' => 'documents.index'];

function toggleModule(Company $company, string $module, bool $active): void
{
    app(ModuleActivation::class)->set($company, $module, $active, platformAdmin());
}

function newCompanyPayload(array $overrides = []): array
{
    return $overrides + [
        'name' => 'Nova', 'legal_name' => 'Nova Ltda', 'cnpj' => CompanyFactory::cnpj(),
        'admin_name' => 'Ana', 'admin_email' => 'ana@nova.test', 'plan' => 'gold',
    ];
}

it('keeps every base module on for companies that have no saved choice', function () {
    $company = Company::factory()->create();
    $this->actingAs(companyAdminFor($company));

    foreach (BASE_MODULES as $route) {
        $this->get(route($route))->assertOk();
    }

    expect(app(ModuleActivation::class)->blockedPermissionModules($company))->toBe(['kanban']);
});

it('blocks a module for the whole company, even its Admin, and shows it locked in the menu', function (string $module, string $route) {
    $company = Company::factory()->create();
    toggleModule($company, $module, false);

    $this->actingAs(companyAdminFor($company));

    $this->get(route($route))->assertForbidden();
    $this->get(route('dashboard'))->assertOk()
        ->assertDontSee('href="'.route($route).'"', false)
        ->assertSee(__('addons.locked_hint'));
})->with(fn () => collect(BASE_MODULES)->map(fn ($route, $module) => [$module, $route])->values()->all());

it('blocks result and post-sale without blocking the tender', function () {
    $company = Company::factory()->create();
    $tender = tenderFor($company);
    toggleModule($company, 'post_sale', false);

    $this->actingAs(companyAdminFor($company));

    $this->get(route('tenders.show', $tender))->assertOk();
    $this->get(route('tenders.results.show', $tender))->assertForbidden();
    $this->get(route('tenders.post-sale.show', $tender))->assertForbidden();
});

it('only affects the chosen company', function () {
    [$a, $b] = [Company::factory()->create(), Company::factory()->create()];
    toggleModule($a, 'quotes', false);

    expect(app(PermissionResolver::class)->allows(companyAdminFor($a), 'quotes'))->toBeFalse()
        ->and(app(PermissionResolver::class)->allows(companyAdminFor($b), 'quotes'))->toBeTrue();
});

it('gives data and role permissions back when the module is released again', function () {
    $company = Company::factory()->create();
    $document = Document::factory()->create(['company_id' => $company->id, 'name' => 'Certidão']);
    $operator = memberFor($company);
    toggleModule($company, 'documents', false);
    expect(app(PermissionResolver::class)->allows($operator, 'documents'))->toBeFalse();

    toggleModule($company, 'documents', true);

    $this->actingAs($operator)->get(route('documents.index'))->assertOk()->assertSee($document->name);
});

it('lets only the platform admin toggle, and audits the change', function () {
    $company = Company::factory()->create();
    $url = route('admin.companies.plan.modules', [$company, 'quotes']);

    $this->actingAs(companyAdminFor($company))->post($url, ['active' => 0])->assertNotFound();
    expect(app(ModuleActivation::class)->isActive($company, 'quotes'))->toBeTrue();

    $this->actingAs(platformAdmin())->post($url, ['active' => 0])->assertRedirect();
    expect(app(ModuleActivation::class)->isActive($company, 'quotes'))->toBeFalse()
        ->and(AuditLog::where('action', 'module.activation.changed')->sole()->meta)->toMatchArray(['module' => 'quotes', 'from' => true, 'to' => false]);

    $this->get(route('admin.companies.plan.edit', $company))->assertOk()
        ->assertSee(__('addons.title'))->assertSee('Orçamentos')->assertSee(__('addons.state_off'));
});

it('creates a company only with the chosen modules', function () {
    $this->actingAs(platformAdmin());
    $this->get(route('admin.companies.create'))->assertOk()->assertSee('name="modules[]"', false);

    $this->post(route('admin.companies.store'), newCompanyPayload(['modules' => ['quotes']]))->assertSessionHasNoErrors();

    expect(app(ModuleActivation::class)->states(Company::where('name', 'Nova')->sole()))->toBe([
        'public_notices' => false, 'kanban' => false, 'quotes' => true, 'calculator' => false, 'post_sale' => false, 'documents' => false,
    ]);
});

it('refuses an unknown module when creating a company', function () {
    $this->actingAs(platformAdmin())
        ->post(route('admin.companies.store'), newCompanyPayload(['modules' => ['bogus']]))
        ->assertSessionHasErrors('modules.0');
});
