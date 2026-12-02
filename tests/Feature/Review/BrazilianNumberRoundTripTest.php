<?php

use App\Models\CommitmentNote;
use App\Models\CommitmentNoteItem;
use App\Models\Company;
use App\Models\PriceSimulation;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Quote;
use App\Models\Supplier;
use App\Models\TenderItem;

/*
| M6a — risco R1b (exigência do diretor de TI): todo formulário de edição que reexibe um valor gravado o mostra em pt-BR
| ("1,5", "1.234,56"), e reenviar sem mudar nada deixa o banco igual (nunca ×1000). Quantidade 1,5 e preço 1.234,56.
*/

/**
 * Campos que o navegador enviaria ao submeter o formulário cujo action termina em $path (valores como estão na tela).
 *
 * @return array{0: string, 1: array<string, mixed>, 2: string}
 */
function submittedFields(string $html, string $path): array
{
    $dom = new DOMDocument;
    libxml_use_internal_errors(true);
    $dom->loadHTML('<?xml encoding="utf-8" ?>'.$html);
    $xpath = new DOMXPath($dom);
    $forms = $xpath->query('//form[@method="POST" or @method="post"]');
    $form = null;

    foreach ($forms as $candidate) {
        if (str_ends_with((string) parse_url($candidate->getAttribute('action'), PHP_URL_PATH), $path)) {
            $form = $candidate;
            break;
        }
    }

    expect($form)->not->toBeNull("Formulário para {$path} não encontrado");

    $pairs = [];
    $inside = $xpath->query('.//input|.//select|.//textarea', $form);
    $outside = $form->getAttribute('id') === '' ? [] : $xpath->query('//*[@form="'.$form->getAttribute('id').'"][self::input or self::select or self::textarea]');

    foreach ([...$inside, ...$outside] as $el) {
        $name = $el->getAttribute('name');

        if ($name === '' || $el->hasAttribute('disabled') || str_contains($name, '__INDEX__') || $name === '_token') {
            continue;
        }

        if ($el->nodeName === 'select') {
            $value = null;
            foreach ($xpath->query('.//option', $el) as $option) {
                $value ??= $option->getAttribute('value');
                if ($option->hasAttribute('selected')) {
                    $value = $option->getAttribute('value');
                }
            }
            $pairs[] = urlencode($name).'='.urlencode((string) $value);

            continue;
        }

        if ($el->nodeName === 'textarea') {
            $pairs[] = urlencode($name).'='.urlencode($el->textContent);

            continue;
        }

        $type = strtolower($el->getAttribute('type'));

        if (in_array($type, ['submit', 'button', 'file'], true) || (in_array($type, ['checkbox', 'radio'], true) && ! $el->hasAttribute('checked'))) {
            continue;
        }

        $pairs[] = urlencode($name).'='.urlencode($el->getAttribute('value'));
    }

    parse_str(implode('&', $pairs), $fields);

    return [$form->getAttribute('action'), $fields, $html];
}

function resubmitUnchanged($test, $user, string $editUrl, string $actionPath, array $show): void
{
    $html = $test->actingAs($user)->get($editUrl)->assertOk()->getContent();

    foreach ($show as $text) {
        expect($html)->toContain('value="'.$text.'"');
    }

    [$action, $fields] = submittedFields($html, $actionPath);

    $test->actingAs($user)->post($action, $fields)->assertSessionHasNoErrors();
}

beforeEach(function () {
    $this->company = Company::factory()->create();
    $this->w = postSaleWorldFor($this->company);
    $this->tender = $this->w['tender'];
    $this->admin = companyAdminFor($this->company);
    $this->item1 = TenderItem::withoutGlobalScopes()->findOrFail($this->w['won1']->id);
    $this->item1->forceFill(['quantity' => '1.500', 'reference_price' => '1234.56', 'awarded_unit_price' => '1234.56', 'awarded_total' => '1851.84'])->save();
});

it('re-displays a tender item in pt-BR and keeps the database unchanged when saved untouched', function () {
    resubmitUnchanged($this, $this->admin, route('tenders.edit', $this->tender), parse_url(route('tenders.update', $this->tender), PHP_URL_PATH), ['1,5', '1.234,56']);

    $item = TenderItem::withoutGlobalScopes()->findOrFail($this->item1->id);
    expect((string) $item->quantity)->toBe('1.500')->and((string) $item->reference_price)->toBe('1234.56');
});

it('keeps what was typed after a validation error and saves the same value when resent', function () {
    $path = parse_url(route('tenders.update', $this->tender), PHP_URL_PATH);
    [$action, $fields] = submittedFields($this->actingAs($this->admin)->get(route('tenders.edit', $this->tender))->getContent(), $path);
    $fields['items'][0]['quantity'] = '1,500';
    $fields['items'][0]['reference_price'] = '1.234,56';
    $fields['number'] = ''; // erro em outro campo: o formulário volta com o que foi digitado

    $page = $this->followingRedirects()->actingAs($this->admin)->from(route('tenders.edit', $this->tender))->post($action, $fields)->getContent();

    expect($page)->toContain('value="1,500"')->and($page)->toContain('value="1.234,56"');

    [$action, $again] = submittedFields($page, $path);
    $again['number'] = 'PE 001/2026';
    $this->actingAs($this->admin)->post($action, $again)->assertSessionHasNoErrors();

    $item = TenderItem::withoutGlobalScopes()->findOrFail($this->item1->id);
    expect((string) $item->quantity)->toBe('1.500')->and((string) $item->reference_price)->toBe('1234.56');
});

it('re-displays an answered quote in pt-BR and keeps the database unchanged when saved untouched', function () {
    $world = quoteWorldFor($this->company, 'Q');
    $quote = Quote::withoutGlobalScopes()->findOrFail($world['quote']->id);
    $quote->forceFill(['status' => 'answered', 'price' => '1234.56', 'freight' => '1234.56', 'tax_pct' => '12.50', 'lead_time_days' => 7, 'answered_at' => $this->company->today()->toDateString(), 'reference_quantity' => '1.500'])->save();

    resubmitUnchanged($this, $this->admin, route('quotes.show', $quote), parse_url(route('quotes.answer', $quote), PHP_URL_PATH), ['1.234,56', '12,50']);

    $quote = Quote::withoutGlobalScopes()->findOrFail($quote->id);
    expect((string) $quote->price)->toBe('1234.56')->and((string) $quote->freight)->toBe('1234.56')->and((string) $quote->tax_pct)->toBe('12.50');
});

it('pre-fills the new quote form with the item quantity in pt-BR', function () {
    $world = quoteWorldFor($this->company, 'Q');
    TenderItem::withoutGlobalScopes()->whereKey($world['item']->id)->update(['quantity' => '1.500']);

    $this->actingAs($this->admin)->get(route('quotes.create', ['tender_item' => $world['item']->uuid]))->assertOk()
        ->assertSee('value="1,5"', false)->assertDontSee('value="1.500"', false);
});

it('re-displays a saved simulation in pt-BR and keeps the database unchanged when saved untouched', function () {
    $simulation = PriceSimulation::factory()->standalone()->create([
        'company_id' => $this->company->id, 'cost' => '1234.56', 'freight' => '1234.56', 'tax_pct' => '8.50', 'margin_pct' => '15.00', 'reference_price' => '9999.99', 'quantity' => '1.500',
    ]);

    resubmitUnchanged($this, $this->admin, route('price-simulations.show', $simulation), parse_url(route('price-simulations.update', $simulation), PHP_URL_PATH), ['1.234,56', '1,5', '9.999,99']);

    $fresh = PriceSimulation::withoutGlobalScopes()->findOrFail($simulation->id);
    expect([(string) $fresh->cost, (string) $fresh->freight, (string) $fresh->quantity, (string) $fresh->reference_price])->toBe(['1234.56', '1234.56', '1.500', '9999.99']);
});

it('re-displays the result form in pt-BR and keeps the database unchanged when saved untouched', function () {
    resubmitUnchanged($this, $this->admin, route('tenders.results.edit', $this->tender), parse_url(route('tenders.results.update', $this->tender), PHP_URL_PATH), ['1.234,56']);

    $item = TenderItem::withoutGlobalScopes()->findOrFail($this->item1->id);
    expect((string) $item->awarded_unit_price)->toBe('1234.56')->and((string) $item->awarded_total)->toBe('1851.84')->and((string) $item->quantity)->toBe('1.500');
});

it('re-displays the commitment note form in pt-BR and keeps the database unchanged when saved untouched', function () {
    $note = CommitmentNote::factory()->forTender($this->tender)->create(['number' => '2026NE000001', 'amount' => '1851.84']);
    $line = CommitmentNoteItem::factory()->forNote($note)->create(['tender_item_id' => $this->item1->id, 'quantity' => '1.500', 'unit_price' => '1234.56']);

    resubmitUnchanged($this, $this->admin, route('tenders.commitment-notes.edit', [$this->tender, $note]), parse_url(route('tenders.commitment-notes.update', [$this->tender, $note]), PHP_URL_PATH), ['1,5', '1.234,56']);

    $fresh = CommitmentNoteItem::withoutGlobalScopes()->findOrFail($line->id);
    expect((string) $fresh->quantity)->toBe('1.500')->and((string) $fresh->unit_price)->toBe('1234.56');
});

it('re-displays the purchase form in pt-BR and keeps the database unchanged when saved untouched', function () {
    $note = CommitmentNote::factory()->forTender($this->tender)->create(['number' => '2026NE000002', 'amount' => '1851.84']);
    $line = CommitmentNoteItem::factory()->forNote($note)->create(['tender_item_id' => $this->item1->id, 'quantity' => '1.500', 'unit_price' => '1234.56']);
    $supplier = Supplier::factory()->create(['company_id' => $this->company->id]);
    $purchase = Purchase::factory()->forItem($line)->forSupplier($supplier)->create(['unit_cost' => '1234.56', 'freight' => '1234.56', 'estimated_tax_pct' => '8.50', 'purchased_at' => '2026-10-05', 'delivery_days' => 10]);

    resubmitUnchanged($this, $this->admin, route('tenders.purchases.edit', [$this->tender, $line]), parse_url(route('tenders.purchases.update', [$this->tender, $line]), PHP_URL_PATH), ['1.234,56', '8,5']);

    $fresh = Purchase::withoutGlobalScopes()->findOrFail($purchase->id);
    expect([(string) $fresh->unit_cost, (string) $fresh->freight, (string) $fresh->estimated_tax_pct])->toBe(['1234.56', '1234.56', '8.50']);
});

it('reads a quantity typed with a thousands dot as thousands at the edge (A7)', function () {
    $publicBody = $this->w['publicBody'];
    $product = Product::withoutGlobalScopes()->findOrFail($this->w['won1']->product_id);
    $body = tenderPayload($publicBody, [
        ['number' => 1, 'product' => $product->uuid, 'quantity' => '1.234', 'unit' => 'Cx', 'reference_price' => '1.234,5'],
        ['number' => 2, 'product' => $product->uuid, 'quantity' => '1.234,5', 'unit' => 'Cx'],
    ], ['number' => 'PE 777/2026']);

    $this->actingAs($this->admin)->post(route('tenders.store'), $body)->assertSessionHasNoErrors();

    $items = TenderItem::withoutGlobalScopes()->whereHas('tender', fn ($q) => $q->withoutGlobalScopes()->where('number', 'PE 777/2026'))->orderBy('number')->get();
    expect((string) $items[0]->quantity)->toBe('1234.000')->and((string) $items[0]->reference_price)->toBe('1234.50')->and((string) $items[1]->quantity)->toBe('1234.500');
});
