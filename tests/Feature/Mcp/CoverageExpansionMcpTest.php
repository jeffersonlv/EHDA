<?php

use App\Models\CommitmentNote;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\PublicBody;
use App\Models\Segment;
use App\Models\Supplier;
use App\Models\SupplierContact;
use App\Models\Tender;
use App\Models\User;
use App\Services\Mcp\McpTokenService;
use Carbon\CarbonImmutable;

require_once __DIR__.'/McpHelpers.php';

/*
| Ampliação da cobertura do MCP: segmentos, ficha de fornecedor e de órgão, notas de empenho, e cadastro
| de produtos em duas etapas. Cada uma com isolamento entre empresas.
*/

function coverageWriteToken(User $user): string
{
    return app(McpTokenService::class)->issue($user, 'Escrita', CarbonImmutable::now('UTC')->addDay(), 'write')['plain'];
}

function coverageConfirm(string $token, array $preview)
{
    return rpc($token, 'tools/call', ['name' => 'confirm_action', 'arguments' => ['preview_id' => $preview['preview_id']]]);
}

it('lists only the segments of the token company', function () {
    $company = iaCompany();
    $other = iaCompany();
    $mine = Segment::factory()->create(['company_id' => $company->getKey(), 'name' => 'Limpeza']);
    $foreign = Segment::factory()->create(['company_id' => $other->getKey(), 'name' => 'Informática']);

    $names = toolPayload(toolCall(issuedToken(companyAdminFor($company)), 'list_segments'))['items'];

    expect(array_column($names, 'uuid'))->toContain($mine->uuid)->not->toContain($foreign->uuid);
});

it('returns the full supplier card with contacts and refuses another company supplier', function () {
    $company = iaCompany();
    $other = iaCompany();
    $token = issuedToken(companyAdminFor($company));
    $supplier = Supplier::factory()->create(['company_id' => $company->getKey(), 'name' => 'Papelaria Sol']);
    SupplierContact::factory()->create(['company_id' => $company->getKey(), 'supplier_id' => $supplier->getKey(), 'name' => 'Ana', 'is_primary' => true]);
    $foreign = Supplier::factory()->create(['company_id' => $other->getKey()]);

    $card = toolPayload(toolCall($token, 'get_supplier', ['supplier' => $supplier->uuid]));

    expect($card['name'])->toBe('Papelaria Sol')
        ->and($card['contacts'][0]['name'])->toBe('Ana')
        ->and($card['contacts'][0]['is_primary'])->toBeTrue()
        ->and(toolCall($token, 'get_supplier', ['supplier' => $foreign->uuid])->json('result.isError'))->toBeTrue();
});

it('returns the full public body card and refuses another company body', function () {
    $company = iaCompany();
    $other = iaCompany();
    $token = issuedToken(companyAdminFor($company));
    $body = PublicBody::factory()->create(['company_id' => $company->getKey(), 'name' => 'Prefeitura X', 'city' => 'Curitiba']);
    $foreign = PublicBody::factory()->create(['company_id' => $other->getKey()]);

    $card = toolPayload(toolCall($token, 'get_public_body', ['public_body' => $body->uuid]));

    expect($card['name'])->toBe('Prefeitura X')
        ->and($card['city'])->toBe('Curitiba')
        ->and(toolCall($token, 'get_public_body', ['public_body' => $foreign->uuid])->json('result.isError'))->toBeTrue();
});

it('lists the commitment notes of a tender with their invoice and refuses another company tender', function () {
    $company = iaCompany();
    $other = iaCompany();
    $token = issuedToken(companyAdminFor($company));
    $tender = Tender::factory()->create(['company_id' => $company->getKey()]);
    $note = CommitmentNote::factory()->create(['tender_id' => $tender->getKey(), 'company_id' => $company->getKey(), 'number' => 'EMP-7']);
    $invoice = new Invoice;
    $invoice->forceFill([
        'company_id' => $company->getKey(), 'commitment_note_id' => $note->getKey(), 'number' => 'NF-9', 'issued_at' => '2026-12-10', 'amount' => '1500.50',
    ])->save();
    $foreign = Tender::factory()->create(['company_id' => $other->getKey()]);

    $payload = toolPayload(toolCall($token, 'list_commitment_notes', ['tender' => $tender->uuid]));

    expect($payload['commitment_notes'][0]['number'])->toBe('EMP-7')
        ->and($payload['commitment_notes'][0]['invoice']['number'])->toBe('NF-9')
        ->and($payload['commitment_notes'][0]['invoice']['amount'])->toBe('1500.50')
        ->and(toolCall($token, 'list_commitment_notes', ['tender' => $foreign->uuid])->json('result.isError'))->toBeTrue();
});

it('creates a product only after confirmation, with its segment and suppliers', function () {
    $company = iaCompany();
    $other = iaCompany();
    $foreignSegment = Segment::factory()->create(['company_id' => $other->getKey()]);
    $user = companyAdminFor($company);
    $token = coverageWriteToken($user);
    $segment = Segment::factory()->create(['company_id' => $company->getKey()]);
    $supplier = Supplier::factory()->create(['company_id' => $company->getKey()]);

    $args = ['name' => 'Caneta azul', 'type' => 'product', 'segment' => $segment->uuid, 'unit' => 'cx', 'suppliers' => [$supplier->uuid]];
    $preview = json_decode(toolCall($token, 'create_product', $args)->json('result.content.0.text'), true);

    expect(Product::query()->withoutGlobalScope('company')->where('name', 'Caneta azul')->exists())->toBeFalse();
    expect(coverageConfirm($token, $preview)->json('result.isError'))->toBeFalse();

    $product = Product::query()->withoutGlobalScope('company')->where('name', 'Caneta azul')->firstOrFail();
    expect($product->company_id)->toBe($company->getKey())
        ->and($product->segment_id)->toBe($segment->getKey())
        ->and($product->suppliers()->count())->toBe(1);

    expect(toolCall($token, 'create_product', ['name' => 'Outro', 'type' => 'product', 'segment' => $foreignSegment->uuid])->json('result.isError'))->toBeTrue();
});

it('updates only the sent fields of a product and keeps its segment', function () {
    $company = iaCompany();
    $other = iaCompany();
    $token = coverageWriteToken(companyAdminFor($company));
    $segment = Segment::factory()->create(['company_id' => $company->getKey()]);
    $product = Product::factory()->create(['company_id' => $company->getKey(), 'segment_id' => $segment->getKey(), 'name' => 'Papel A4', 'unit' => 'resma']);
    $foreign = Product::factory()->create(['company_id' => $other->getKey()]);

    $preview = json_decode(toolCall($token, 'update_product', ['product' => $product->uuid, 'unit' => 'pct'])->json('result.content.0.text'), true);
    expect(coverageConfirm($token, $preview)->json('result.isError'))->toBeFalse();

    $product->refresh();
    expect($product->name)->toBe('Papel A4')
        ->and($product->unit)->toBe('pct')
        ->and($product->segment_id)->toBe($segment->getKey());

    expect(toolCall($token, 'update_product', ['product' => $foreign->uuid, 'unit' => 'x'])->json('result.isError'))->toBeTrue();
});

it('does not offer the product write tools to a read-only token', function () {
    $company = iaCompany();
    $names = collect(rpc(issuedToken(companyAdminFor($company)), 'tools/list')->json('result.tools'))->pluck('name');

    expect($names)->toContain('list_segments', 'get_supplier', 'list_commitment_notes')
        ->and($names)->not->toContain('create_product', 'update_product');
});
