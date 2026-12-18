<?php

use App\Models\Tender;
use App\Models\TenderItem;
use App\Models\User;
use App\Services\Mcp\McpTokenService;
use Carbon\CarbonImmutable;

require_once __DIR__.'/McpHelpers.php';

/*
| Resultado por item via MCP: só depois da sessão, total calculado pelo servidor, isolamento entre empresas.
*/

function resultsToken(User $user): string
{
    return app(McpTokenService::class)->issue($user, 'Escrita', CarbonImmutable::now('UTC')->addDay(), 'write')['plain'];
}

it('informs the result of an item after the session, with the total computed by the server', function () {
    $company = iaCompany();
    $token = resultsToken(companyAdminFor($company));
    $tender = Tender::factory()->create(['company_id' => $company->getKey(), 'session_at' => now('UTC')->subDay()]);
    $item = TenderItem::factory()->create(['tender_id' => $tender->getKey(), 'number' => 1, 'quantity' => '10.000']);

    $preview = json_decode(toolCall($token, 'inform_tender_results', [
        'tender' => $tender->uuid,
        'items' => [['uuid' => $item->uuid, 'result' => 'won', 'position' => 1, 'awarded_unit_price' => '17.90']],
    ])->json('result.content.0.text'), true);

    expect($item->fresh()->result->value)->toBe('pending');

    expect(rpc($token, 'tools/call', ['name' => 'confirm_action', 'arguments' => ['preview_id' => $preview['preview_id']]])->json('result.isError'))->toBeFalse();

    $item->refresh();
    expect($item->result->value)->toBe('won')
        ->and((string) $item->awarded_unit_price)->toStartWith('17.9')
        ->and((string) $item->awarded_total)->toStartWith('179');
});

it('refuses a result before the session and an item of another tender', function () {
    $company = iaCompany();
    $token = resultsToken(companyAdminFor($company));
    $future = Tender::factory()->create(['company_id' => $company->getKey(), 'session_at' => now('UTC')->addDays(5)]);
    $futureItem = TenderItem::factory()->create(['tender_id' => $future->getKey(), 'number' => 1]);

    expect(toolCall($token, 'inform_tender_results', ['tender' => $future->uuid, 'items' => [['uuid' => $futureItem->uuid, 'result' => 'lost']]])->json('result.isError'))->toBeTrue();

    $past = Tender::factory()->create(['company_id' => $company->getKey(), 'session_at' => now('UTC')->subDay()]);
    $otherItem = TenderItem::factory()->create(['tender_id' => $past->getKey(), 'number' => 1]);

    expect(toolCall($token, 'inform_tender_results', ['tender' => $future->uuid, 'items' => [['uuid' => $otherItem->uuid, 'result' => 'lost']]])->json('result.isError'))->toBeTrue()
        ->and($otherItem->fresh()->result->value)->toBe('pending');
});
