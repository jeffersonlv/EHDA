<?php

use App\Models\Supplier;
use App\Models\SupplierContact;
use App\Services\Mcp\McpTokenService;
use Carbon\CarbonImmutable;

require_once __DIR__.'/McpHelpers.php';

/*
| Contato de fornecedor via MCP: só os campos enviados mudam; contato de outra empresa é "não encontrado".
*/

it('updates only the sent fields of a supplier contact, and refuses another company contact', function () {
    $company = iaCompany();
    $other = iaCompany();
    $user = companyAdminFor($company);
    $token = app(McpTokenService::class)->issue($user, 'Escrita', CarbonImmutable::now('UTC')->addDay(), 'write')['plain'];
    $supplier = Supplier::factory()->create(['company_id' => $company->getKey()]);
    $contact = SupplierContact::factory()->create(['supplier_id' => $supplier->getKey(), 'name' => 'Ana', 'phone' => '1133334444']);
    $foreign = SupplierContact::factory()->create(['supplier_id' => Supplier::factory()->create(['company_id' => $other->getKey()])->getKey(), 'name' => 'Alheia']);

    $preview = json_decode(toolCall($token, 'update_supplier_contact', ['contact' => $contact->uuid, 'email' => 'ana@exemplo.com'])->json('result.content.0.text'), true);
    expect(rpc($token, 'tools/call', ['name' => 'confirm_action', 'arguments' => ['preview_id' => $preview['preview_id']]])->json('result.isError'))->toBeFalse();

    $contact->refresh();
    expect($contact->email)->toBe('ana@exemplo.com')
        ->and($contact->name)->toBe('Ana')
        ->and($contact->phone)->toBe('1133334444');

    expect(toolCall($token, 'update_supplier_contact', ['contact' => $foreign->uuid, 'name' => 'X'])->json('result.isError'))->toBeTrue()
        ->and($foreign->fresh()->name)->toBe('Alheia');
});
