<?php

use App\Enums\Module;
use App\Enums\PermissionAction;
use App\Enums\PermissionEffect;
use App\Services\Permissions\PermissionManager;

require_once __DIR__.'/McpHelpers.php';

/*
| Faturamento do painel via MCP (só leitura): mesmas permissões da tela, 6 meses por padrão e rankings de até 10.
*/

it('lists billing_analytics for read and write tokens', function () {
    $company = iaCompany();
    $names = collect(rpc(issuedToken(companyAdminFor($company)), 'tools/list')->json('result.tools'))->pluck('name')->all();

    expect($names)->toContain('billing_analytics');
});

it('answers the default period of six months with the months series', function () {
    $company = iaCompany();
    $payload = toolPayload(toolCall(issuedToken(companyAdminFor($company)), 'billing_analytics'));

    expect($payload['months'])->toHaveCount(6)
        ->and($payload['from'])->toHaveLength(7)
        ->and($payload['suppliers'])->toBeArray()->and(count($payload['suppliers']))->toBeLessThanOrEqual(10);
});

it('refuses a malformed period', function () {
    $company = iaCompany();
    $response = toolCall(issuedToken(companyAdminFor($company)), 'billing_analytics', ['de' => '2026/01']);

    expect($response->json('result.isError'))->toBeTrue();
});

it('hides the monthly money series without the post-sale permission', function () {
    $company = iaCompany();
    $user = memberFor($company, 'operator');
    app(PermissionManager::class)->setOverride($user, Module::PostSale, PermissionAction::View, PermissionEffect::Deny);

    $payload = toolPayload(toolCall(issuedToken($user), 'billing_analytics'));

    expect($payload['months'])->toBe([]);
});
