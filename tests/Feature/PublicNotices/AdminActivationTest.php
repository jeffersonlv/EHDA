<?php

use App\Models\Company;
use App\Services\Addons\ModuleActivation;

/*
| Ativação feita só pelo admin da plataforma, por empresa (ADR-0023, D2, ADR-0016).
*/

it('lets the platform admin activate the module for a company', function () {
    $company = Company::factory()->create();

    $this->actingAs(platformAdmin())
        ->post(route('admin.companies.plan.modules', [$company, 'public_notices']), ['active' => 1])
        ->assertRedirect();

    expect(app(ModuleActivation::class)->isActive($company, 'public_notices'))->toBeTrue();
});

it('does not let a company admin activate the module for itself', function () {
    $company = Company::factory()->create();

    $this->actingAs(companyAdminFor($company))
        ->post(route('admin.companies.plan.modules', [$company, 'public_notices']), ['active' => 1])
        ->assertNotFound();

    expect(app(ModuleActivation::class)->isActive($company, 'public_notices'))->toBeFalse();
});

it('rejects a non-boolean value', function () {
    $company = Company::factory()->create();

    $this->actingAs(platformAdmin())
        ->post(route('admin.companies.plan.modules', [$company, 'public_notices']), ['active' => 'talvez'])
        ->assertSessionHasErrors('active');
});
