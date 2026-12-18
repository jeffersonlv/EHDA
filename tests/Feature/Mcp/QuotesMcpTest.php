<?php

use App\Models\Company;
use App\Models\Product;
use App\Models\Quote;
use App\Models\Supplier;
use App\Models\SupplierContact;
use App\Models\User;
use App\Services\Mcp\McpTokenService;
use Carbon\CarbonImmutable;

require_once __DIR__.'/McpHelpers.php';

/*
| Pedido de orçamento e lista de orçamentos via MCP: contato do próprio fornecedor, fornecedor e produto da
| empresa do token, prévia antes de gravar e confirmação única.
*/

function quoteWriteToken(User $user): string
{
    return app(McpTokenService::class)->issue($user, 'Escrita', CarbonImmutable::now('UTC')->addDay(), 'write')['plain'];
}

/** @return array{product: Product, supplier: Supplier, contact: SupplierContact} */
function quoteSetup(Company $company): array
{
    $supplier = Supplier::factory()->create(['company_id' => $company->getKey(), 'active' => true]);

    return [
        'product' => Product::factory()->create(['company_id' => $company->getKey()]),
        'supplier' => $supplier,
        'contact' => SupplierContact::factory()->create(['supplier_id' => $supplier->getKey()]),
    ];
}

function quoteArgs(array $setup, array $overrides = []): array
{
    return array_merge([
        'product' => $setup['product']->uuid,
        'reference_quantity' => '2.500',
        'requested_at' => CarbonImmutable::now('UTC')->subDay()->format('Y-m-d'),
        'suppliers' => [$setup['supplier']->uuid],
        'contacts' => [$setup['supplier']->uuid => $setup['contact']->uuid],
    ], $overrides);
}

it('previews quote requests without writing, then creates one quote per supplier once confirmed', function () {
    $company = iaCompany();
    $token = quoteWriteToken(companyAdminFor($company));
    $setup = quoteSetup($company);

    $preview = json_decode(toolCall($token, 'request_quotes', quoteArgs($setup))->json('result.content.0.text'), true);

    expect($preview['status'])->toBe('previa')
        ->and(Quote::query()->withoutGlobalScope('company')->count())->toBe(0);

    expect(rpc($token, 'tools/call', ['name' => 'confirm_action', 'arguments' => ['preview_id' => $preview['preview_id']]])->json('result.isError'))->toBeFalse()
        ->and(Quote::query()->withoutGlobalScope('company')->count())->toBe(1);

    $quote = Quote::query()->withoutGlobalScope('company')->first();
    expect($quote->company_id)->toBe($company->getKey())
        ->and($quote->contact_id)->toBe($setup['contact']->getKey())
        ->and($quote->answered_at)->toBeNull();
});

it('refuses a contact that belongs to another supplier', function () {
    $company = iaCompany();
    $token = quoteWriteToken(companyAdminFor($company));
    $setup = quoteSetup($company);
    $otherSupplier = Supplier::factory()->create(['company_id' => $company->getKey()]);
    $otherContact = SupplierContact::factory()->create(['supplier_id' => $otherSupplier->getKey()]);

    $response = toolCall($token, 'request_quotes', quoteArgs($setup, ['contacts' => [$setup['supplier']->uuid => $otherContact->uuid]]));

    expect($response->json('result.isError'))->toBeTrue()
        ->and(Quote::query()->withoutGlobalScope('company')->count())->toBe(0);
});

it('refuses a supplier or product of another company, a future request date and an inactive supplier', function () {
    $company = iaCompany();
    $other = iaCompany();
    $token = quoteWriteToken(companyAdminFor($company));
    $setup = quoteSetup($company);
    $foreign = quoteSetup($other);

    expect(toolCall($token, 'request_quotes', quoteArgs($setup, ['suppliers' => [$foreign['supplier']->uuid], 'contacts' => [$foreign['supplier']->uuid => $foreign['contact']->uuid]]))->json('result.isError'))->toBeTrue()
        ->and(toolCall($token, 'request_quotes', quoteArgs($setup, ['product' => $foreign['product']->uuid]))->json('result.isError'))->toBeTrue()
        ->and(toolCall($token, 'request_quotes', quoteArgs($setup, ['requested_at' => CarbonImmutable::now('UTC')->addDays(3)->format('Y-m-d')]))->json('result.isError'))->toBeTrue();

    $setup['supplier']->update(['active' => false]);
    expect(toolCall($token, 'request_quotes', quoteArgs($setup))->json('result.isError'))->toBeTrue()
        ->and(Quote::query()->withoutGlobalScope('company')->count())->toBe(0);
});

it('lists quotes of the company only, ten per page, with the answered or awaiting status', function () {
    $company = iaCompany();
    $other = iaCompany();
    $token = issuedToken(companyAdminFor($company));
    $setup = quoteSetup($company);
    $foreign = quoteSetup($other);

    Quote::factory()->count(12)->sequence(fn ($sequence) => ['number' => $sequence->index + 1])->create(['company_id' => $company->getKey(), 'product_id' => $setup['product']->getKey(), 'supplier_id' => $setup['supplier']->getKey(), 'contact_id' => $setup['contact']->getKey()]);
    Quote::factory()->create(['company_id' => $other->getKey(), 'product_id' => $foreign['product']->getKey(), 'supplier_id' => $foreign['supplier']->getKey(), 'contact_id' => $foreign['contact']->getKey()]);

    $first = toolPayload(toolCall($token, 'list_quotes', ['per_page' => 50]));

    expect($first['items'])->toHaveCount(10)
        ->and($first['next_page'])->toBe(2)
        ->and($first['items'][0])->not->toHaveKey('contact')
        ->and(collect($first['items'])->pluck('status')->unique()->all())->each->toBeIn(['awaiting', 'answered']);

    $awaiting = toolPayload(toolCall($token, 'list_quotes', ['status' => 'awaiting']));
    expect(collect($awaiting['items'])->every(fn ($q) => $q['status'] === 'awaiting'))->toBeTrue();
});
