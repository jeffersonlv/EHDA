<?php

use App\Models\Product;
use App\Models\Quote;
use App\Models\Supplier;
use App\Models\SupplierContact;

require_once __DIR__.'/McpHelpers.php';

/*
| Comparativo de orçamentos via MCP (só leitura): mesma conta da tela, isolamento entre empresas.
*/

it('compares the quotes of a product with the same lowest-price flags as the screen', function () {
    $company = iaCompany();
    $token = issuedToken(companyAdminFor($company));
    $product = Product::factory()->create(['company_id' => $company->getKey()]);
    $cheap = Supplier::factory()->create(['company_id' => $company->getKey()]);
    $dear = Supplier::factory()->create(['company_id' => $company->getKey()]);

    foreach ([[$cheap, '10.00', 1], [$dear, '12.00', 2]] as [$supplier, $price, $number]) {
        $contact = SupplierContact::factory()->create(['supplier_id' => $supplier->getKey()]);
        Quote::factory()->create([
            'company_id' => $company->getKey(), 'product_id' => $product->getKey(), 'supplier_id' => $supplier->getKey(),
            'contact_id' => $contact->getKey(), 'number' => $number, 'reference_quantity' => '2.000', 'unit' => 'UN',
            'price' => $price, 'freight' => '0.00', 'lead_time_days' => 5, 'status' => 'answered', 'answered_at' => now('UTC')->subDay(),
            'requested_at' => now('UTC')->subDays(3)->toDateString(),
        ]);
    }

    $payload = toolPayload(toolCall($token, 'compare_quotes', ['product' => $product->uuid, 'quantity' => '2']));

    expect($payload['answered'])->toBe(2)
        ->and($payload['rows'][0]['supplier'])->toBe($cheap->name)
        ->and($payload['rows'][0]['lowest_price'])->toBeTrue()
        ->and($payload['rows'][1]['lowest_price'])->toBeFalse()
        ->and($payload['rows'][0]['total'])->not->toBeNull();
});

it('answers a product of another company as not found', function () {
    $company = iaCompany();
    $other = iaCompany();
    $token = issuedToken(companyAdminFor($company));
    $foreign = Product::factory()->create(['company_id' => $other->getKey()]);

    $response = toolCall($token, 'compare_quotes', ['product' => $foreign->uuid]);

    expect($response->json('result.isError'))->toBeTrue();
});
