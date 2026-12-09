<?php

use App\Models\Company;
use App\Models\User;
use App\Services\Mcp\McpTokenService;
use App\Services\Plans\PlanManager;
use Carbon\CarbonImmutable;

function iaCompany(string $plan = 'ia', ?CarbonImmutable $endsOn = null): Company
{
    $company = Company::factory()->create();
    app(PlanManager::class)->createManual($company, $plan, $endsOn);

    return $company;
}

function issuedToken(User $user, int $days = 90): string
{
    return app(McpTokenService::class)->issue($user, 'Teste', CarbonImmutable::now('UTC')->addDays($days))['plain'];
}

function rpc(string $token, string $method, array $params = [], int $id = 1)
{
    return test()->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => $id, 'method' => $method, 'params' => $params], ['Authorization' => "Bearer {$token}"]);
}

function toolCall(string $token, string $name, array $arguments = [])
{
    return rpc($token, 'tools/call', ['name' => $name, 'arguments' => $arguments]);
}

function toolPayload($response): array
{
    return json_decode($response->json('result.content.0.text'), true)['dados'];
}
