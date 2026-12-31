<?php

use App\Models\Company;

/*
| Central de avisos: a lista de atenção do painel em tela própria, só com dados da empresa.
*/

it('lists the attention items of the own company and filters by kind', function () {
    $companyA = Company::factory()->create();
    $companyB = Company::factory()->create();
    dashWorld($companyA, 1, 'A');
    dashWorld($companyB, 1, 'B');

    $all = test()->actingAs(companyAdminFor($companyA))->get(route('notifications.index'))->assertOk()->getContent();
    expect($all)->toContain('data-alert="quote"')->and($all)->not->toContain('data-alert="none"');

    $filtered = test()->actingAs(companyAdminFor($companyA))->get(route('notifications.index', ['tipo' => 'quote']))->assertOk()->getContent();
    expect($filtered)->toContain('data-alert="quote"')->and($filtered)->not->toContain('data-alert="pending"');
});

it('ignores unknown kinds instead of filtering by them', function () {
    $company = Company::factory()->create();
    dashWorld($company, 1, 'C');

    $html = test()->actingAs(companyAdminFor($company))->get(route('notifications.index', ['tipo' => 'inventado']))->assertOk()->getContent();
    expect($html)->toContain('data-alert=');
});
