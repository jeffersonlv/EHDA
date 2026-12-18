<?php

use App\Models\CommitmentNote;
use App\Models\Invoice;
use App\Models\Purchase;
use App\Models\Tender;
use App\Models\User;
use App\Services\Mcp\McpTokenService;
use Carbon\CarbonImmutable;

require_once __DIR__.'/McpHelpers.php';

/*
| Pós-venda via MCP: marcar compra como recebida e salvar a nota fiscal da nota de empenho, com isolamento
| entre empresas e confirmação em duas etapas.
*/

function postSaleWriteToken(User $user): string
{
    return app(McpTokenService::class)->issue($user, 'Escrita', CarbonImmutable::now('UTC')->addDay(), 'write')['plain'];
}

function postSaleConfirm(string $token, array $preview)
{
    return rpc($token, 'tools/call', ['name' => 'confirm_action', 'arguments' => ['preview_id' => $preview['preview_id']]]);
}

it('marks a purchase as received and unmarks it after confirmation', function () {
    $company = iaCompany();
    $token = postSaleWriteToken(companyAdminFor($company));
    $purchase = Purchase::factory()->create(['company_id' => $company->getKey()]);

    $preview = json_decode(toolCall($token, 'set_purchase_received', ['purchase' => $purchase->uuid, 'received' => true])->json('result.content.0.text'), true);
    expect($purchase->fresh()->received_at)->toBeNull();

    expect(postSaleConfirm($token, $preview)->json('result.isError'))->toBeFalse()
        ->and($purchase->fresh()->received_at)->not->toBeNull();

    $back = json_decode(toolCall($token, 'set_purchase_received', ['purchase' => $purchase->uuid, 'received' => false])->json('result.content.0.text'), true);
    expect(postSaleConfirm($token, $back)->json('result.isError'))->toBeFalse()
        ->and($purchase->fresh()->received_at)->toBeNull();
});

it('refuses a purchase of another company as not found', function () {
    $company = iaCompany();
    $other = iaCompany();
    $token = postSaleWriteToken(companyAdminFor($company));
    $foreign = Purchase::factory()->create(['company_id' => $other->getKey()]);

    expect(toolCall($token, 'set_purchase_received', ['purchase' => $foreign->uuid, 'received' => true])->json('result.isError'))->toBeTrue()
        ->and($foreign->fresh()->received_at)->toBeNull();
});

it('creates the invoice of a commitment note once confirmed and corrects it on a second save', function () {
    $company = iaCompany();
    $token = postSaleWriteToken(companyAdminFor($company));
    $tender = Tender::factory()->create(['company_id' => $company->getKey()]);
    $note = CommitmentNote::factory()->create(['tender_id' => $tender->getKey(), 'company_id' => $company->getKey()]);

    $args = ['commitment_note' => $note->uuid, 'number' => 'NF-100', 'issued_at' => '2026-12-10', 'amount' => '1500.50'];
    $preview = json_decode(toolCall($token, 'save_invoice', $args)->json('result.content.0.text'), true);

    expect(Invoice::query()->withoutGlobalScope('company')->count())->toBe(0);
    expect(postSaleConfirm($token, $preview)->json('result.isError'))->toBeFalse();

    $invoice = Invoice::query()->withoutGlobalScope('company')->first();
    expect($invoice->number)->toBe('NF-100')
        ->and((string) $invoice->amount)->toBe('1500.50');

    $fix = json_decode(toolCall($token, 'save_invoice', array_merge($args, ['number' => 'NF-101']))->json('result.content.0.text'), true);
    expect(postSaleConfirm($token, $fix)->json('result.isError'))->toBeFalse()
        ->and(Invoice::query()->withoutGlobalScope('company')->count())->toBe(1)
        ->and($invoice->fresh()->number)->toBe('NF-101');
});
