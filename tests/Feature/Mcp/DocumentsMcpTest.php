<?php

use App\Models\Document;
use App\Models\User;
use App\Services\Mcp\McpTokenService;
use Carbon\CarbonImmutable;

require_once __DIR__.'/McpHelpers.php';

/*
| Documentos via MCP: listagem só de metadados (sem arquivo), alteração de nome e validade, isolamento entre empresas.
*/

function docWriteToken(User $user): string
{
    return app(McpTokenService::class)->issue($user, 'Escrita', CarbonImmutable::now('UTC')->addDay(), 'write')['plain'];
}

it('lists the documents of the company without the file and marks the expired ones', function () {
    $company = iaCompany();
    $other = iaCompany();
    $token = issuedToken(companyAdminFor($company));
    Document::factory()->create(['company_id' => $company->getKey(), 'name' => 'CND Federal', 'valid_until' => now($company->timezone())->subDay()->toDateString()]);
    Document::factory()->create(['company_id' => $company->getKey(), 'name' => 'Alvará', 'valid_until' => now($company->timezone())->addYear()->toDateString()]);
    Document::factory()->create(['company_id' => $other->getKey(), 'name' => 'Documento alheio']);

    $all = toolPayload(toolCall($token, 'list_documents'));
    expect(collect($all['items'])->pluck('name')->all())->toBe(['Alvará', 'CND Federal'])
        ->and(json_encode($all))->not->toContain('Documento alheio')
        ->and(json_encode($all))->not->toContain('path');

    $expired = toolPayload(toolCall($token, 'list_documents', ['expired' => true]));
    expect(collect($expired['items'])->pluck('name')->all())->toBe(['CND Federal']);
});

it('changes the name and the validity, keeps the file, and refuses a foreign document', function () {
    $company = iaCompany();
    $other = iaCompany();
    $token = docWriteToken(companyAdminFor($company));
    $document = Document::factory()->create(['company_id' => $company->getKey(), 'name' => 'Antigo', 'valid_until' => null]);
    $path = $document->path;
    $foreign = Document::factory()->create(['company_id' => $other->getKey(), 'name' => 'Alheio']);

    $preview = json_decode(toolCall($token, 'update_document', ['document' => $document->uuid, 'name' => 'CND Estadual', 'valid_until' => '2027-03-31'])->json('result.content.0.text'), true);
    expect(rpc($token, 'tools/call', ['name' => 'confirm_action', 'arguments' => ['preview_id' => $preview['preview_id']]])->json('result.isError'))->toBeFalse();

    $document->refresh();
    expect($document->name)->toBe('CND Estadual')
        ->and($document->valid_until->toDateString())->toBe('2027-03-31')
        ->and($document->path)->toBe($path);

    expect(toolCall($token, 'update_document', ['document' => $foreign->uuid, 'name' => 'X'])->json('result.isError'))->toBeTrue()
        ->and($foreign->fresh()->name)->toBe('Alheio');
});
