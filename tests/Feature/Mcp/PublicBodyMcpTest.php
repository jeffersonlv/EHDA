<?php

use App\Enums\Module;
use App\Enums\PermissionAction;
use App\Enums\PermissionEffect;
use App\Models\AuditLog;
use App\Models\PublicBody;
use App\Models\User;
use App\Services\Mcp\McpTokenService;
use App\Services\Permissions\PermissionManager;
use Carbon\CarbonImmutable;

require_once __DIR__.'/McpHelpers.php';

/*
| Órgãos públicos via MCP: listar, cadastrar e atualizar. Escrita em duas etapas (prévia e confirmação),
| isolamento entre empresas (404 para uuid de outra empresa) e permissão checada na confirmação.
*/

function publicBodyWriteToken(User $user): string
{
    return app(McpTokenService::class)->issue($user, 'Escrita', CarbonImmutable::now('UTC')->addDay(), 'write')['plain'];
}

/** @return array<string, mixed> */
function publicBodyPreview($response): array
{
    return json_decode($response->json('result.content.0.text'), true);
}

function publicBodyConfirm(string $token, string $previewId)
{
    return rpc($token, 'tools/call', ['name' => 'confirm_action', 'arguments' => ['preview_id' => $previewId]]);
}

it('lists only the company public bodies, without CNPJ or notes', function () {
    $company = iaCompany();
    $other = iaCompany();
    $token = issuedToken(companyAdminFor($company));

    PublicBody::factory()->create(['company_id' => $company->getKey(), 'name' => 'Prefeitura de Alfa', 'cnpj' => '11222333000181', 'notes' => 'segredo interno']);
    PublicBody::factory()->create(['company_id' => $other->getKey(), 'name' => 'Prefeitura de Outra']);

    $response = toolCall($token, 'list_public_bodies', ['q' => 'Prefeitura']);
    $items = json_decode($response->json('result.content.0.text'), true)['dados']['items'];

    expect($items)->toHaveCount(1)
        ->and($items[0]['name'])->toBe('Prefeitura de Alfa')
        ->and($items[0])->toHaveKeys(['uuid', 'name', 'sphere', 'state', 'city'])
        ->and($items[0])->not->toHaveKey('cnpj')
        ->and($response->getContent())->not->toContain('segredo interno')
        ->and($response->getContent())->not->toContain('Prefeitura de Outra');
});

it('previews a new public body without writing, then writes it once on confirmation', function () {
    $company = iaCompany();
    $token = publicBodyWriteToken(companyAdminFor($company));

    $preview = toolCall($token, 'create_public_body', ['name' => 'Prefeitura de Beta', 'sphere' => 'municipal', 'state' => 'SP', 'city' => 'Campinas']);
    $body = publicBodyPreview($preview);

    expect($body['status'])->toBe('previa')
        ->and(PublicBody::query()->withoutGlobalScope('company')->count())->toBe(0);

    $confirmed = publicBodyConfirm($token, $body['preview_id']);

    expect($confirmed->json('result.isError'))->toBeFalse()
        ->and(PublicBody::query()->withoutGlobalScope('company')->count())->toBe(1);

    $saved = PublicBody::query()->withoutGlobalScope('company')->first();
    expect($saved->company_id)->toBe($company->getKey())
        ->and($saved->name)->toBe('Prefeitura de Beta')
        ->and($saved->city)->toBe('Campinas')
        ->and(AuditLog::query()->where('action', 'like', 'mcp%')->exists() || AuditLog::query()->exists())->toBeTrue();

    $again = publicBodyConfirm($token, $body['preview_id']);
    expect($again->json('result.isError'))->toBeTrue()
        ->and(PublicBody::query()->withoutGlobalScope('company')->count())->toBe(1);
});

it('requires the name to create a public body', function () {
    $company = iaCompany();
    $token = publicBodyWriteToken(companyAdminFor($company));

    $response = toolCall($token, 'create_public_body', ['city' => 'Campinas']);

    expect($response->json('result.isError'))->toBeTrue()
        ->and(PublicBody::query()->withoutGlobalScope('company')->count())->toBe(0);
});

it('refuses a duplicate name in the same company but accepts it in another company', function () {
    $company = iaCompany();
    $other = iaCompany();
    $token = publicBodyWriteToken(companyAdminFor($company));
    $otherToken = publicBodyWriteToken(companyAdminFor($other));
    PublicBody::factory()->create(['company_id' => $company->getKey(), 'name' => 'Prefeitura de Gama']);
    PublicBody::factory()->create(['company_id' => $other->getKey(), 'name' => 'Prefeitura de Delta']);

    $duplicate = toolCall($token, 'create_public_body', ['name' => 'Prefeitura de Gama']);
    expect($duplicate->json('result.isError'))->toBeTrue();

    $otherCompany = toolCall($otherToken, 'create_public_body', ['name' => 'Prefeitura de Gama']);
    expect(publicBodyPreview($otherCompany)['status'])->toBe('previa');
});

it('keeps a CNPJ warning as a notice in the preview and still allows saving', function () {
    $company = iaCompany();
    $token = publicBodyWriteToken(companyAdminFor($company));

    $preview = publicBodyPreview(toolCall($token, 'create_public_body', ['name' => 'Prefeitura de Épsilon', 'cnpj' => '11.222.333/0001-00']));

    expect($preview['previa']['avisos'])->toHaveCount(1)
        ->and($preview['previa']['fields']['cnpj'])->toBe('11222333000100');

    $confirmed = publicBodyConfirm($token, $preview['preview_id']);
    expect($confirmed->json('result.isError'))->toBeFalse();
});

it('updates only the fields sent and keeps the others', function () {
    $company = iaCompany();
    $token = publicBodyWriteToken(companyAdminFor($company));
    $body = PublicBody::factory()->create([
        'company_id' => $company->getKey(), 'name' => 'Prefeitura de Zeta', 'city' => 'Campinas', 'phone' => '1933334444',
    ]);

    $preview = publicBodyPreview(toolCall($token, 'update_public_body', ['public_body' => $body->uuid, 'phone' => '1955556666']));
    expect($body->fresh()->phone)->toBe('1933334444');

    expect(publicBodyConfirm($token, $preview['preview_id'])->json('result.isError'))->toBeFalse();

    $body->refresh();
    expect($body->phone)->toBe('1955556666')
        ->and($body->name)->toBe('Prefeitura de Zeta')
        ->and($body->city)->toBe('Campinas');
});

it('clears a field sent empty and keeps the own name on update', function () {
    $company = iaCompany();
    $token = publicBodyWriteToken(companyAdminFor($company));
    $body = PublicBody::factory()->create(['company_id' => $company->getKey(), 'name' => 'Prefeitura de Eta', 'city' => 'Campinas']);

    $preview = publicBodyPreview(toolCall($token, 'update_public_body', ['public_body' => $body->uuid, 'city' => '', 'name' => 'Prefeitura de Eta']));
    expect(publicBodyConfirm($token, $preview['preview_id'])->json('result.isError'))->toBeFalse();

    $body->refresh();
    expect($body->city)->toBeNull()
        ->and($body->name)->toBe('Prefeitura de Eta');
});

it('refuses to rename to a name used by another public body of the company', function () {
    $company = iaCompany();
    $token = publicBodyWriteToken(companyAdminFor($company));
    PublicBody::factory()->create(['company_id' => $company->getKey(), 'name' => 'Prefeitura de Teta']);
    $body = PublicBody::factory()->create(['company_id' => $company->getKey(), 'name' => 'Prefeitura de Iota']);

    $response = toolCall($token, 'update_public_body', ['public_body' => $body->uuid, 'name' => 'Prefeitura de Teta']);

    expect($response->json('result.isError'))->toBeTrue()
        ->and($body->fresh()->name)->toBe('Prefeitura de Iota');
});

it('answers a public body of another company as not found and changes nothing', function () {
    $company = iaCompany();
    $other = iaCompany();
    $token = publicBodyWriteToken(companyAdminFor($company));
    $foreign = PublicBody::factory()->create(['company_id' => $other->getKey(), 'name' => 'Prefeitura de Kappa', 'city' => 'Recife']);

    $response = toolCall($token, 'update_public_body', ['public_body' => $foreign->uuid, 'city' => 'Campinas']);

    expect($response->json('result.isError'))->toBeTrue()
        ->and($response->json('result.content.0.text'))->toContain('não encontrado')
        ->and($foreign->fresh()->city)->toBe('Recife');
});

it('refuses an update with no field to change', function () {
    $company = iaCompany();
    $token = publicBodyWriteToken(companyAdminFor($company));
    $body = PublicBody::factory()->create(['company_id' => $company->getKey()]);

    $response = toolCall($token, 'update_public_body', ['public_body' => $body->uuid]);

    expect($response->json('result.isError'))->toBeTrue();
});

it('refuses create from a user without the permission, and refuses a confirmation after the permission is lost', function () {
    $company = iaCompany();
    $manager = app(PermissionManager::class);
    $denied = memberFor($company, 'operator');
    $manager->setOverride($denied, Module::PublicBodies, PermissionAction::Create, PermissionEffect::Deny);

    expect(toolCall(publicBodyWriteToken($denied), 'create_public_body', ['name' => 'Prefeitura de Lambda'])->json('result.isError'))->toBeTrue()
        ->and(PublicBody::query()->withoutGlobalScope('company')->count())->toBe(0);

    // Prévia feita com a permissão; a permissão some antes da confirmação: nada grava.
    $user = memberFor($company, 'operator');
    $token = publicBodyWriteToken($user);
    $preview = publicBodyPreview(toolCall($token, 'create_public_body', ['name' => 'Prefeitura de Mu']));
    $manager->setOverride($user, Module::PublicBodies, PermissionAction::Create, PermissionEffect::Deny);

    expect(publicBodyConfirm($token, $preview['preview_id'])->json('result.isError'))->toBeTrue()
        ->and(PublicBody::query()->withoutGlobalScope('company')->where('name', 'Prefeitura de Mu')->exists())->toBeFalse();
});

it('refuses writes from a read-only token', function () {
    $company = iaCompany();
    $read = issuedToken(companyAdminFor($company));
    $body = PublicBody::factory()->create(['company_id' => $company->getKey()]);

    expect(toolCall($read, 'create_public_body', ['name' => 'Prefeitura de Nu'])->json('result.isError'))->toBeTrue()
        ->and(toolCall($read, 'update_public_body', ['public_body' => $body->uuid, 'city' => 'X'])->json('result.isError'))->toBeTrue()
        ->and(PublicBody::query()->withoutGlobalScope('company')->where('name', 'Prefeitura de Nu')->exists())->toBeFalse();
});
