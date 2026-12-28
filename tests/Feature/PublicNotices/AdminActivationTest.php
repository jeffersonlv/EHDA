<?php

use App\Models\Company;
use App\Services\PublicNotices\PublicNoticeActivation;

/*
| Ativação feita só pelo admin da plataforma, por empresa (ADR-0023, D2, ADR-0016).
*/

it('lets the platform admin activate the module for a company', function () {
    $company = Company::factory()->create();

    $this->actingAs(platformAdmin())
        ->post(route('admin.companies.plan.public-notices', $company), ['active' => 1])
        ->assertRedirect();

    expect(app(PublicNoticeActivation::class)->isActiveFor($company))->toBeTrue();
});

it('does not let a company admin activate the module for itself', function () {
    $company = Company::factory()->create();

    $this->actingAs(companyAdminFor($company))
        ->post(route('admin.companies.plan.public-notices', $company), ['active' => 1])
        ->assertNotFound();

    expect(app(PublicNoticeActivation::class)->isActiveFor($company))->toBeFalse();
});

it('rejects a non-boolean value', function () {
    $company = Company::factory()->create();

    $this->actingAs(platformAdmin())
        ->post(route('admin.companies.plan.public-notices', $company), ['active' => 'talvez'])
        ->assertSessionHasErrors('active');
});
