<?php

use App\Models\CommitmentNote;
use App\Models\CommitmentNoteItem;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\Tender;
use App\Services\Mcp\McpTokenService;
use Carbon\CarbonImmutable;

require_once __DIR__.'/McpHelpers.php';

/*
| Compra de item da nota de empenho via MCP: prévia, confirmação, isolamento entre empresas.
*/

it('saves the purchase of a commitment note item after confirmation, and refuses another company item', function () {
    $company = iaCompany();
    $other = iaCompany();
    $token = app(McpTokenService::class)->issue(companyAdminFor($company), 'Escrita', CarbonImmutable::now('UTC')->addDay(), 'write')['plain'];
    $tender = Tender::factory()->create(['company_id' => $company->getKey()]);
    $note = CommitmentNote::factory()->create(['tender_id' => $tender->getKey(), 'company_id' => $company->getKey()]);
    $line = CommitmentNoteItem::factory()->create(['commitment_note_id' => $note->getKey(), 'company_id' => $company->getKey()]);
    $supplier = Supplier::factory()->create(['company_id' => $company->getKey()]);
    $foreignTender = Tender::factory()->create(['company_id' => $other->getKey()]);
    $foreignNote = CommitmentNote::factory()->create(['tender_id' => $foreignTender->getKey(), 'company_id' => $other->getKey()]);
    $foreignLine = CommitmentNoteItem::factory()->create(['commitment_note_id' => $foreignNote->getKey(), 'company_id' => $other->getKey()]);

    $args = ['commitment_note_item' => $line->uuid, 'supplier' => $supplier->uuid, 'purchased_at' => '2026-12-10', 'unit_cost' => '17.90', 'freight' => '0.00', 'delivery_days' => 5];
    $preview = json_decode(toolCall($token, 'save_purchase', $args)->json('result.content.0.text'), true);

    expect(Purchase::query()->withoutGlobalScope('company')->count())->toBe(0);
    expect(rpc($token, 'tools/call', ['name' => 'confirm_action', 'arguments' => ['preview_id' => $preview['preview_id']]])->json('result.isError'))->toBeFalse();

    $purchase = Purchase::query()->withoutGlobalScope('company')->first();
    expect($purchase->supplier_id)->toBe($supplier->getKey())
        ->and((string) $purchase->unit_cost)->toStartWith('17.9');

    expect(toolCall($token, 'save_purchase', array_merge($args, ['commitment_note_item' => $foreignLine->uuid]))->json('result.isError'))->toBeTrue()
        ->and(Purchase::query()->withoutGlobalScope('company')->count())->toBe(1);
});
