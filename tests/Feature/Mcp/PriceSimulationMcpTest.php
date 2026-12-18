<?php

use App\Models\PriceSimulation;
use App\Models\User;
use App\Services\Mcp\McpTokenService;
use Carbon\CarbonImmutable;

require_once __DIR__.'/McpHelpers.php';

/*
| Simulações de preço via MCP: prévia com o preço final calculado pelo servidor, correção, listagem só da empresa.
*/

function simWriteToken(User $user): string
{
    return app(McpTokenService::class)->issue($user, 'Escrita', CarbonImmutable::now('UTC')->addDay(), 'write')['plain'];
}

function simArgs(array $overrides = []): array
{
    return array_merge([
        'title' => 'Galão 20L', 'cost' => '80.00', 'freight' => '150.00', 'tax_pct' => '6.5',
        'margin_pct' => '12', 'quantity' => '200',
    ], $overrides);
}

it('previews the simulation with the server price, then saves it without origin once confirmed', function () {
    $company = iaCompany();
    $token = simWriteToken(companyAdminFor($company));

    $preview = json_decode(toolCall($token, 'create_price_simulation', simArgs())->json('result.content.0.text'), true);

    expect($preview['status'])->toBe('previa')
        ->and($preview['previa']['final_price'])->toBeString()
        ->and(PriceSimulation::query()->withoutGlobalScope('company')->count())->toBe(0);

    expect(rpc($token, 'tools/call', ['name' => 'confirm_action', 'arguments' => ['preview_id' => $preview['preview_id']]])->json('result.isError'))->toBeFalse();

    $saved = PriceSimulation::query()->withoutGlobalScope('company')->first();
    expect($saved->company_id)->toBe($company->getKey())
        ->and($saved->quote_id)->toBeNull()
        ->and($saved->tender_item_id)->toBeNull()
        ->and($saved->title)->toBe('Galão 20L');
});

it('refuses a tax plus margin of 100% or more and a missing quantity', function () {
    $company = iaCompany();
    $token = simWriteToken(companyAdminFor($company));

    expect(toolCall($token, 'create_price_simulation', simArgs(['tax_pct' => '60', 'margin_pct' => '45']))->json('result.isError'))->toBeTrue()
        ->and(toolCall($token, 'create_price_simulation', simArgs(['quantity' => '']))->json('result.isError'))->toBeTrue()
        ->and(PriceSimulation::query()->withoutGlobalScope('company')->count())->toBe(0);
});

it('corrects a saved simulation and keeps its origin untouched', function () {
    $company = iaCompany();
    $token = simWriteToken(companyAdminFor($company));
    $sim = PriceSimulation::factory()->create(['company_id' => $company->getKey(), 'title' => 'Antigo', 'cost' => '10.00', 'freight' => '0.00', 'tax_pct' => '5.00', 'margin_pct' => '10.00', 'quantity' => '1.000']);

    $preview = json_decode(toolCall($token, 'update_price_simulation', simArgs(['simulation' => $sim->uuid, 'title' => 'Novo']))->json('result.content.0.text'), true);
    expect($sim->fresh()->title)->toBe('Antigo');

    expect(rpc($token, 'tools/call', ['name' => 'confirm_action', 'arguments' => ['preview_id' => $preview['preview_id']]])->json('result.isError'))->toBeFalse();

    $sim->refresh();
    expect($sim->title)->toBe('Novo')
        ->and((string) $sim->quantity)->toStartWith('200');
});

it('answers a simulation of another company as not found', function () {
    $company = iaCompany();
    $other = iaCompany();
    $token = simWriteToken(companyAdminFor($company));
    $foreign = PriceSimulation::factory()->create(['company_id' => $other->getKey(), 'title' => 'Alheia']);

    $response = toolCall($token, 'update_price_simulation', simArgs(['simulation' => $foreign->uuid]));

    expect($response->json('result.isError'))->toBeTrue()
        ->and($foreign->fresh()->title)->toBe('Alheia');
});

it('lists only the company simulations, ten per page', function () {
    $company = iaCompany();
    $other = iaCompany();
    $token = issuedToken(companyAdminFor($company));
    PriceSimulation::factory()->count(11)->create(['company_id' => $company->getKey()]);
    PriceSimulation::factory()->create(['company_id' => $other->getKey(), 'title' => 'Outra empresa']);

    $payload = toolPayload(toolCall($token, 'list_price_simulations', ['per_page' => 50]));

    expect($payload['items'])->toHaveCount(10)
        ->and($payload['next_page'])->toBe(2)
        ->and(json_encode($payload))->not->toContain('Outra empresa');
});
