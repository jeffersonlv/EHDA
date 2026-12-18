<?php

use App\Models\Company;
use App\Models\Product;
use App\Models\PublicBody;
use App\Models\Tender;
use App\Models\TenderItem;
use App\Models\User;
use App\Services\Mcp\McpTokenService;
use Carbon\CarbonImmutable;

require_once __DIR__.'/McpHelpers.php';

/*
| Edição do cabeçalho de edital via MCP: itens intactos, número único por órgão, sessão no futuro,
| isolamento entre empresas e confirmação em duas etapas.
*/

function tenderEditToken(User $user): string
{
    return app(McpTokenService::class)->issue($user, 'Escrita', CarbonImmutable::now('UTC')->addDay(), 'write')['plain'];
}

function tenderWithItem(Company $company): Tender
{
    $tender = Tender::factory()->create(['company_id' => $company->getKey(), 'number' => 'PE 010/2026']);
    $product = Product::factory()->create(['company_id' => $company->getKey()]);
    TenderItem::factory()->create(['tender_id' => $tender->getKey(), 'product_id' => $product->getKey(), 'number' => 1, 'quantity' => '2.500', 'unit' => 'UN']);

    return $tender;
}

function tenderPreviewId($response): string
{
    return json_decode($response->json('result.content.0.text'), true)['preview_id'];
}

it('changes only the header fields sent and keeps the items as they are', function () {
    $company = iaCompany();
    $token = tenderEditToken(companyAdminFor($company));
    $tender = tenderWithItem($company);

    $preview = toolCall($token, 'update_tender', ['uuid' => $tender->uuid, 'object' => 'Aquisição de galões']);
    expect($tender->fresh()->object)->not->toBe('Aquisição de galões');

    expect(rpc($token, 'tools/call', ['name' => 'confirm_action', 'arguments' => ['preview_id' => tenderPreviewId($preview)]])->json('result.isError'))->toBeFalse();

    $tender->refresh();
    expect($tender->object)->toBe('Aquisição de galões')
        ->and($tender->number)->toBe('PE 010/2026')
        ->and($tender->items()->count())->toBe(1)
        ->and((string) $tender->items()->first()->quantity)->toStartWith('2.5');
});

it('refuses a number already used in the same public body, and a past session', function () {
    $company = iaCompany();
    $token = tenderEditToken(companyAdminFor($company));
    $tender = tenderWithItem($company);
    Tender::factory()->create(['company_id' => $company->getKey(), 'public_body_id' => $tender->public_body_id, 'number' => 'PE 020/2026']);

    expect(toolCall($token, 'update_tender', ['uuid' => $tender->uuid, 'number' => 'PE 020/2026'])->json('result.isError'))->toBeTrue()
        ->and(toolCall($token, 'update_tender', ['uuid' => $tender->uuid, 'session_date' => '2020-01-10', 'session_time' => '10:00'])->json('result.isError'))->toBeTrue()
        ->and($tender->fresh()->number)->toBe('PE 010/2026');
});

it('answers a tender of another company as not found and changes nothing', function () {
    $company = iaCompany();
    $other = iaCompany();
    $token = tenderEditToken(companyAdminFor($company));
    $foreign = tenderWithItem($other);

    $response = toolCall($token, 'update_tender', ['uuid' => $foreign->uuid, 'object' => 'Outro']);

    expect($response->json('result.isError'))->toBeTrue()
        ->and($response->json('result.content.0.text'))->toContain('não encontrado')
        ->and($foreign->fresh()->object)->not->toBe('Outro');
});

it('refuses an update with nothing to change and a public body of another company', function () {
    $company = iaCompany();
    $other = iaCompany();
    $token = tenderEditToken(companyAdminFor($company));
    $tender = tenderWithItem($company);
    $foreignBody = PublicBody::factory()->create(['company_id' => $other->getKey()]);

    expect(toolCall($token, 'update_tender', ['uuid' => $tender->uuid])->json('result.isError'))->toBeTrue()
        ->and(toolCall($token, 'update_tender', ['uuid' => $tender->uuid, 'public_body' => $foreignBody->uuid])->json('result.isError'))->toBeTrue();
});

it('replaces the item list when items are sent, creating a new item', function () {
    $company = iaCompany();
    $token = tenderEditToken(companyAdminFor($company));
    $tender = tenderWithItem($company);
    $existing = TenderItem::withoutGlobalScopes()->where('tender_id', $tender->getKey())->first();
    $product = Product::factory()->create(['company_id' => $company->getKey()]);

    $preview = publicBodyPreviewOf(toolCall($token, 'update_tender', ['uuid' => $tender->uuid, 'items' => [
        ['uuid' => $existing->uuid, 'number' => 1, 'product' => Product::withoutGlobalScopes()->findOrFail($existing->product_id)->uuid, 'quantity' => '2.500', 'unit' => 'UN'],
        ['number' => 2, 'product' => $product->uuid, 'quantity' => '4'],
    ]]));

    expect(rpc($token, 'tools/call', ['name' => 'confirm_action', 'arguments' => ['preview_id' => $preview['preview_id']]])->json('result.isError'))->toBeFalse();

    expect(TenderItem::withoutGlobalScopes()->where('tender_id', $tender->getKey())->count())->toBe(2)
        ->and(TenderItem::withoutGlobalScopes()->where('tender_id', $tender->getKey())->where('number', 2)->exists())->toBeTrue();
});

function publicBodyPreviewOf($response): array
{
    return json_decode($response->json('result.content.0.text'), true);
}
