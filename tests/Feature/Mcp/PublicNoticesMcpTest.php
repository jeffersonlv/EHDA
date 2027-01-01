<?php

use App\Models\Pncp\PublicNotice;
use App\Services\Addons\ModuleActivation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;

require_once __DIR__.'/McpHelpers.php';

beforeEach(function () {
    Artisan::call('migrate:fresh', ['--database' => 'pncp', '--path' => 'database/migrations/pncp', '--realpath' => false]);
});

/*
| Licitações abertas do PNCP via MCP (A08): busca e ficha. Dados do PNCP são públicos; o que isola entre
| empresas é a ativação do módulo, que precisa estar ligada na empresa do token.
*/

function mcpNotice(array $attributes = []): PublicNotice
{
    return PublicNotice::query()->create(array_merge([
        'uuid' => (string) Str::uuid(),
        'pncp_control_number' => (string) Str::uuid(),
        'org_cnpj' => '11111111000111',
        'org_name' => 'PREFEITURA EXEMPLO',
        'uf' => 'SP',
        'municipality' => 'Exemplópolis',
        'modality_code' => 6,
        'modality_name' => 'Pregão - Eletrônico',
        'year' => 2026,
        'sequence' => random_int(1, 999999),
        'object' => 'Aquisição de material de escritório',
        'estimated_value' => 1000,
        'proposals_close_at' => CarbonImmutable::now()->addDays(5),
        'is_valid' => true,
        'pncp_url' => 'https://pncp.gov.br/app/editais/11111111000111/2026/1',
        'items_collected_at' => now(),
        'files_collected_at' => now(),
    ], $attributes));
}

it('refuses public notices while the module is not active for the company', function () {
    $company = iaCompany();
    $token = issuedToken(companyAdminFor($company));
    $notice = mcpNotice();

    expect(toolCall($token, 'search_public_notices', ['q' => 'escritorio'])->json('result.isError'))->toBeTrue()
        ->and(toolCall($token, 'get_public_notice', ['notice' => $notice->uuid])->json('result.isError'))->toBeTrue();
});

it('searches and details a public notice once the module is active, hiding a secret budget', function () {
    $company = iaCompany();
    $admin = companyAdminFor($company);
    app(ModuleActivation::class)->set($company, 'public_notices', true, platformAdmin());
    $token = issuedToken($admin);
    $open = mcpNotice(['object' => 'Aquisicao de material de escritorio']);
    $secret = mcpNotice(['object' => 'Aquisicao de material de escritorio sigiloso', 'budget_secret' => true]);

    $found = toolPayload(toolCall($token, 'search_public_notices', ['q' => 'escritorio']));
    expect(array_column($found['items'], 'uuid'))->toContain($open->uuid, $secret->uuid);

    $detail = toolPayload(toolCall($token, 'get_public_notice', ['notice' => $open->uuid]));
    expect($detail['estimated_value'])->toBe('1000.00')
        ->and($detail['pncp_url'])->toBe('https://pncp.gov.br/app/editais/11111111000111/2026/1');

    $hidden = toolPayload(toolCall($token, 'get_public_notice', ['notice' => $secret->uuid]));
    expect($hidden['estimated_value'])->toBeNull();
});

it('keeps the module off for another company even when the first one activated it', function () {
    $active = iaCompany();
    $other = iaCompany();
    app(ModuleActivation::class)->set($active, 'public_notices', true, platformAdmin());
    $notice = mcpNotice();

    $otherToken = issuedToken(companyAdminFor($other));
    expect(toolCall($otherToken, 'get_public_notice', ['notice' => $notice->uuid])->json('result.isError'))->toBeTrue();
});

it('refuses a malformed notice uuid and a notice that does not exist', function () {
    $company = iaCompany();
    app(ModuleActivation::class)->set($company, 'public_notices', true, platformAdmin());
    $token = issuedToken(companyAdminFor($company));

    expect(toolCall($token, 'get_public_notice', ['notice' => 'nao-e-uuid'])->json('result.isError'))->toBeTrue()
        ->and(toolCall($token, 'get_public_notice', ['notice' => (string) Str::uuid()])->json('result.isError'))->toBeTrue();
});
