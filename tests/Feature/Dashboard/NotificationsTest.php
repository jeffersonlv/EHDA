<?php

use App\Models\Company;
use App\Models\NotificationRead;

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

it('marks and unmarks notices only for the current user, without touching other companies', function () {
    $companyA = Company::factory()->create();
    $companyB = Company::factory()->create();
    dashWorld($companyA, 1, 'A');
    dashWorld($companyB, 1, 'B');
    $adminA = companyAdminFor($companyA);
    $adminB = companyAdminFor($companyB);

    $html = test()->actingAs($adminA)->get(route('notifications.index'))->assertOk()->getContent();
    preg_match_all('/name="keys\[\]" value="([a-f0-9]{40})"/', $html, $matches);
    $keys = array_values(array_unique($matches[1]));
    expect($keys)->not->toBeEmpty();

    test()->actingAs($adminA)->post(route('notifications.mark'), ['keys' => $keys, 'state' => 'read'])->assertRedirect();
    expect(NotificationRead::withoutGlobalScopes()->where('user_id', $adminA->id)->count())->toBe(count($keys));

    $afterA = test()->actingAs($adminA)->get(route('notifications.index'))->assertOk()->getContent();
    expect($afterA)->toMatch('/>Lido<\/span>/');

    $afterB = test()->actingAs($adminB)->get(route('notifications.index'))->assertOk()->getContent();
    expect($afterB)->not->toMatch('/>Lido<\/span>/');

    test()->actingAs($adminA)->post(route('notifications.mark'), ['keys' => $keys, 'state' => 'unread'])->assertRedirect();
    expect(NotificationRead::withoutGlobalScopes()->where('user_id', $adminA->id)->count())->toBe(0);
});

it('rejects malformed notice keys', function () {
    $company = Company::factory()->create();
    dashWorld($company, 1, 'M');

    test()->actingAs(companyAdminFor($company))
        ->post(route('notifications.mark'), ['keys' => ['not-a-hash'], 'state' => 'read'])
        ->assertSessionHasErrors('keys.0');
});
