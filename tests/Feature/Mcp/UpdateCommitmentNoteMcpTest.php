<?php

use App\Models\CommitmentNote;
use App\Models\CommitmentNoteItem;
use App\Models\Tender;
use App\Models\TenderItem;
use App\Services\Mcp\McpTokenService;
use Carbon\CarbonImmutable;

require_once __DIR__.'/McpHelpers.php';

/*
| Correção de nota de empenho via MCP: número, data e itens; nota de outra empresa é "não encontrada".
*/

it('corrects the number and the item quantity of a commitment note after confirmation, and refuses another company note', function () {
    $company = iaCompany();
    $other = iaCompany();
    $token = app(McpTokenService::class)->issue(companyAdminFor($company), 'Escrita', CarbonImmutable::now('UTC')->addDay(), 'write')['plain'];

    $tender = Tender::factory()->create(['company_id' => $company->getKey()]);
    $note = CommitmentNote::factory()->create(['tender_id' => $tender->getKey(), 'company_id' => $company->getKey(), 'number' => '2026NE000001']);
    $line = CommitmentNoteItem::factory()->create(['commitment_note_id' => $note->getKey(), 'company_id' => $company->getKey(), 'quantity' => '5.000', 'unit_price' => '10.00']);

    $foreignTender = Tender::factory()->create(['company_id' => $other->getKey()]);
    $foreignNote = CommitmentNote::factory()->create(['tender_id' => $foreignTender->getKey(), 'company_id' => $other->getKey()]);

    $args = ['commitment_note' => $note->uuid, 'number' => '2026NE000002', 'issued_at' => '2026-12-10', 'items' => [
        ['tender_item' => TenderItem::withoutGlobalScopes()->findOrFail($line->tender_item_id)->uuid, 'quantity' => '3', 'unit_price' => '12.00'],
    ]];
    $preview = json_decode(toolCall($token, 'update_commitment_note', $args)->json('result.content.0.text'), true);

    expect($note->fresh()->number)->toBe('2026NE000001');
    expect(rpc($token, 'tools/call', ['name' => 'confirm_action', 'arguments' => ['preview_id' => $preview['preview_id']]])->json('result.isError'))->toBeFalse();

    $note->refresh();
    expect($note->number)->toBe('2026NE000002')
        ->and($note->items()->count())->toBe(1)
        ->and((string) $note->items()->first()->quantity)->toStartWith('3');

    expect(toolCall($token, 'update_commitment_note', array_merge($args, ['commitment_note' => $foreignNote->uuid]))->json('result.isError'))->toBeTrue()
        ->and($foreignNote->fresh()->number)->not->toBe('2026NE000002');
});
