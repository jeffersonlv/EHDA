<?php

use App\Enums\Module;
use App\Enums\PermissionAction;
use App\Enums\PermissionEffect;
use App\Enums\TenderItemResult;
use App\Models\CommitmentNote;
use App\Models\CommitmentNoteItem;
use App\Models\Company;
use App\Models\Product;
use App\Models\TenderItem;
use App\Services\Permissions\PermissionManager;

/*
| A01 (item 5): em "Informar resultado" um item podia ficar sem total. Reproduzido: preço digitado com "R$" não
| era lido (nem no navegador, que mostrava "—", nem no servidor). Cobre todos os estados de linha:
| travado por empenho, vencido sem preço, preço com espaços ou "R$", quantidade fracionada e com milhar.
*/

beforeEach(function () {
    $this->company = Company::factory()->create();
    $this->company->updateSettings(['timezone' => 'America/Sao_Paulo']);
    $this->w = postSaleWorldFor($this->company);
    $this->tender = $this->w['tender'];
    $this->admin = companyAdminFor($this->company);
});

function resultRows($test): string
{
    return $test->actingAs($test->admin)->get(route('tenders.results.edit', $test->tender))->assertOk()->getContent();
}

/** Total exibido na linha do item $number (texto do <span data-total>). */
function rowTotal(string $html, int $number): string
{
    $uuid = TenderItem::withoutGlobalScopes()->where('tender_id', test()->tender->id)->where('number', $number)->value('uuid');
    $row = collect(explode('<tr data-row', $html))->first(fn (string $chunk) => str_contains($chunk, 'name="items[') && str_contains($chunk, $uuid)) ?? '';
    preg_match('/<span data-total>(.*?)<\/span>/s', $row, $t);

    return trim($t[1] ?? '');
}

it('renders the total of every row state', function () {
    $product = fn (string $name) => Product::factory()->create(['company_id' => $this->company->id, 'name' => $name])->id;
    $item = fn (int $n, string $qty, ?string $price) => TenderItem::factory()->forTender($this->tender)->result(TenderItemResult::Won)
        ->create(['number' => $n, 'product_id' => $product("Estado {$n}"), 'quantity' => $qty, 'unit' => 'Un', 'awarded_unit_price' => $price, 'awarded_total' => null]);

    $fractional = $item(4, '12.500', '10.00');
    $thousands = $item(5, '2500.000', '1234.56');
    $noPrice = $item(6, '1000.000', null);
    $locked = $item(7, '12.500', '46.00');
    $note = CommitmentNote::query()->forceCreate(['company_id' => $this->company->id, 'tender_id' => $this->tender->id, 'number' => '2026NE000001', 'issued_at' => now()->toDateString(), 'amount' => '575.00', 'created_by' => $this->admin->id, 'updated_by' => $this->admin->id]);
    CommitmentNoteItem::query()->forceCreate(['company_id' => $this->company->id, 'commitment_note_id' => $note->id, 'tender_item_id' => $locked->id, 'quantity' => '12.500', 'unit_price' => '46.00']);

    $html = resultRows($this);

    expect(rowTotal($html, 1))->toBe('R$ 27.600,00')       // 600 × 46,00
        ->and(rowTotal($html, 2))->toBe('R$ 21.000,00')    // quantidade 1.200 (milhar)
        ->and(rowTotal($html, 3))->toBe('Não se aplica')   // perdeu
        ->and(rowTotal($html, 4))->toBe('R$ 125,00')       // quantidade fracionada 12,5
        ->and(rowTotal($html, 5))->toBe('R$ 3.086.400,00') // 2.500 × 1.234,56
        ->and(rowTotal($html, 6))->toBe('—')               // venceu sem preço: ainda sem total
        ->and(rowTotal($html, 7))->toBe('R$ 575,00')       // travado por empenho
        ->and($html)->toContain('data-quantity="12,5"')->toContain('data-quantity="1.200"');
});

it('renders the total when the price comes back typed with spaces or R$ after a validation error', function (string $typed) {
    $body = ['items' => [
        ['uuid' => $this->w['won1']->uuid, 'result' => 'won', 'awarded_unit_price' => $typed, 'position' => ''],
        ['uuid' => $this->w['won2']->uuid, 'result' => 'won', 'awarded_unit_price' => '17,50', 'position' => ''],
        ['uuid' => $this->w['lost']->uuid, 'result' => 'lost', 'position' => ''],
    ]];

    $this->actingAs($this->admin)->from(route('tenders.results.edit', $this->tender))
        ->put(route('tenders.results.update', $this->tender), $body)->assertSessionHasNoErrors();

    expect(TenderItem::withoutGlobalScopes()->find($this->w['won1']->id)->awarded_total)->toBe('27600.00');
})->with(['R$ 46,00', 'r$46,00', ' R$  46,00 ', ' 46,00 ', '4 6,00', 'R$ 46']);

it('keeps refusing a price that is not a number', function (string $typed) {
    $body = ['items' => [
        ['uuid' => $this->w['won1']->uuid, 'result' => 'won', 'awarded_unit_price' => $typed, 'position' => ''],
        ['uuid' => $this->w['won2']->uuid, 'result' => 'won', 'awarded_unit_price' => '17,50', 'position' => ''],
        ['uuid' => $this->w['lost']->uuid, 'result' => 'lost', 'position' => ''],
    ]];

    $this->actingAs($this->admin)->put(route('tenders.results.update', $this->tender), $body)->assertSessionHasErrors('items.0.awarded_unit_price');
})->with(['US$ 46,00', 'R$', 'R$ R$ 46', '46,001']);

it('denies the result form to who cannot edit it', function () {
    $viewer = memberFor($this->company, 'operator');
    app(PermissionManager::class)->setOverride($viewer, Module::PostSale, PermissionAction::Update, PermissionEffect::Deny);

    $this->actingAs($viewer)->get(route('tenders.results.edit', $this->tender))->assertForbidden();
});
