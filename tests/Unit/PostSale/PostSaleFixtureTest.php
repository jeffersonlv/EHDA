<?php

use App\Support\BrazilianNumber;
use App\Support\PostSale\AwardedTotal;
use App\Support\PostSale\CommitmentArithmetic;
use App\Support\PostSale\ItemMargin;
use App\Support\PostSale\ItemMarginInput;
use App\Support\PostSale\MarginCalculator;
use App\Support\PostSale\PostSaleException;

// Fixture do diretor de TI (tests/Fixtures/post-sale-cases.json): fonte da verdade, calculada de forma independente.
dataset('awarded total cases', function () {
    $cases = json_decode(file_get_contents(dirname(__DIR__, 2).'/Fixtures/post-sale-cases.json'), true)['awarded_total'];

    return collect($cases)->mapWithKeys(fn (array $case) => [$case['name'] => [$case]])->all();
});

dataset('commitment quantity cases', function () {
    $cases = json_decode(file_get_contents(dirname(__DIR__, 2).'/Fixtures/post-sale-cases.json'), true)['commitment_quantity'];

    return collect($cases)->mapWithKeys(fn (array $case) => [$case['name'] => [$case]])->all();
});

dataset('item margin cases', function () {
    $cases = json_decode(file_get_contents(dirname(__DIR__, 2).'/Fixtures/post-sale-cases.json'), true)['item_margin'];

    return collect($cases)->mapWithKeys(fn (array $case) => [$case['name'] => [$case]])->all();
});

dataset('consolidated margin cases', function () {
    $cases = json_decode(file_get_contents(dirname(__DIR__, 2).'/Fixtures/post-sale-cases.json'), true)['consolidated_margin'];

    return collect($cases)->mapWithKeys(fn (array $case) => [$case['name'] => [$case]])->all();
});

dataset('taxed margin cases', function () {
    $cases = json_decode(file_get_contents(dirname(__DIR__, 2).'/Fixtures/post-sale-cases.json'), true)['taxed_margin'];

    return collect($cases)->mapWithKeys(fn (array $case) => [$case['name'] => [$case]])->all();
});

dataset('consolidated taxed margin cases', function () {
    $cases = json_decode(file_get_contents(dirname(__DIR__, 2).'/Fixtures/post-sale-cases.json'), true)['consolidated_taxed_margin'];

    return collect($cases)->mapWithKeys(fn (array $case) => [$case['name'] => [$case]])->all();
});

// As classes puras só aceitam decimal canônico (R1): o teste faz o papel da borda (Form Request) e converte o texto pt-BR do diretor.
function br(?string $value): ?string
{
    return $value === null ? null : BrazilianNumber::parse($value);
}

function marginFromFixture(array $i): ItemMargin
{
    return MarginCalculator::item(ItemMarginInput::fromStrings(br($i['sale_unit_price']), br($i['quantity']), br($i['unit_cost']), br($i['freight']), br($i['estimated_tax_pct'])));
}

it('calcula a margem do item conforme o caso (R4–R8)', function (array $case) {
    $m = marginFromFixture($case['input']);
    $e = $case['expected'];

    expect([
        'sale_cents' => $m->saleCents, 'product_cents' => $m->productCents, 'cost_cents' => $m->costCents,
        'gross_margin_cents' => $m->grossMarginCents, 'gross_margin_bp' => $m->grossMarginBp,
        'estimated_tax_cents' => $m->estimatedTaxCents, 'calculated_margin_cents' => $m->calculatedMarginCents,
        'calculated_margin_bp' => $m->calculatedMarginBp,
    ])->toBe($e);
})->with('item margin cases');

// A03: o grupo taxed_margin traz decimais canônicos (com ponto), como a borda os entrega às classes puras.
it('calcula a margem tributada e a diferença do item conforme o caso (R9, R12)', function (array $case) {
    $i = $case['input'];
    $run = fn () => MarginCalculator::item(ItemMarginInput::fromStrings($i['sale_unit_price'], $i['quantity'], $i['unit_cost'], $i['freight'], $i['estimated_tax_pct'], $i['actual_tax_pct']));

    if (isset($case['expected']['error'])) {
        try {
            $run();
            $this->fail('Esperava o erro '.$case['expected']['error']);
        } catch (PostSaleException $e) {
            expect($e->reason)->toBe($case['expected']['error']);
        }

        return;
    }

    $m = $run();

    expect([
        'sale_cents' => $m->saleCents, 'cost_cents' => $m->costCents,
        'gross_margin_cents' => $m->grossMarginCents, 'gross_margin_bp' => $m->grossMarginBp,
        'estimated_tax_cents' => $m->estimatedTaxCents, 'calculated_margin_cents' => $m->calculatedMarginCents,
        'calculated_margin_bp' => $m->calculatedMarginBp, 'actual_tax_cents' => $m->actualTaxCents,
        'taxed_margin_cents' => $m->taxedMarginCents, 'taxed_margin_bp' => $m->taxedMarginBp,
        'delta_cents' => $m->deltaCents, 'delta_bp' => $m->deltaBp,
    ])->toBe($case['expected']);
})->with('taxed margin cases');

it('consolida a margem tributada e a diferença só sobre B ∩ C (R9, R11, R12)', function () {
    $item = fn (string $sale, string $qty, string $cost, string $freight, ?string $est, ?string $real) => MarginCalculator::item(ItemMarginInput::fromStrings($sale, $qty, $cost, $freight, $est, $real));
    $pe112 = MarginCalculator::consolidate([
        $item('46.00', '600', '29.50', '850.00', '8.5', '9.25'),
        $item('17.50', '1200', '11.25', '600.00', '8.5', '9.25'),
        null,
    ]);

    expect([$pe112->totalItems, $pe112->taxedCount, $pe112->deltaCount, $pe112->actualTaxCents, $pe112->taxedMarginCents, $pe112->taxedMarginBp, $pe112->effectiveActualTaxBp, $pe112->deltaCents, $pe112->deltaBp])
        ->toBe([3, 2, 2, 449_550, 1_145_450, 2_357, 925, -36_450, -75])
        ->and([$pe112->effectiveEstimatedTaxBp, $pe112->calculatedMarginCents])->toBe([850, 1_181_900]);

    // Item só com tributo real, item só com estimado e item completo: Δ só com o completo; tributada com dois.
    $mixed = MarginCalculator::consolidate([
        $item('20.00', '100', '12.00', '100.00', null, '9'),
        $item('20.00', '100', '12.00', '100.00', '9', null),
        $item('20.00', '100', '12.00', '100.00', '10', '7.5'),
    ]);

    expect([$mixed->calculatedCount, $mixed->taxedCount, $mixed->deltaCount, $mixed->taxedMarginCents, $mixed->deltaCents, $mixed->deltaBp])
        ->toBe([2, 2, 1, 52_000 + 55_000, 5_000, 250]);

    $none = MarginCalculator::consolidate([$item('20.00', '100', '12.00', '100.00', '9', null)]);
    expect([$none->taxedCount, $none->taxedMarginCents, $none->deltaCents, $none->deltaBp, $none->effectiveActualTaxBp])->toBe([0, null, null, null, null]);
});

// A03 (REV12-09): grupo do diretor; decimais canônicos; item nulo = sem compra/NF. C = itens com tributo real; Δ só sobre os que têm estimado E real.
it('consolida a margem tributada e a diferença do edital conforme o caso (R11 real, R12)', function (array $case) {
    $items = array_map(fn ($i) => $i === null ? null : MarginCalculator::item(ItemMarginInput::fromStrings($i['sale_unit_price'], $i['quantity'], $i['unit_cost'], $i['freight'], $i['estimated_tax_pct'], $i['actual_tax_pct'])), $case['items']);
    $c = MarginCalculator::consolidate($items);

    expect([
        'total_items' => $c->totalItems, 'taxed_count' => $c->taxedCount, 'delta_count' => $c->deltaCount,
        'taxed_sale_cents' => $c->taxedSaleCents, 'actual_tax_cents' => $c->actualTaxCents,
        'taxed_margin_cents' => $c->taxedMarginCents, 'taxed_margin_bp' => $c->taxedMarginBp,
        'effective_actual_tax_bp' => $c->effectiveActualTaxBp, 'delta_cents' => $c->deltaCents, 'delta_bp' => $c->deltaBp,
    ])->toBe($case['expected']);
})->with('consolidated taxed margin cases');

it('consolida a margem do edital conforme o caso (R10)', function (array $case) {
    $c = MarginCalculator::consolidate(array_map(fn ($i) => $i === null ? null : marginFromFixture($i), $case['items']));

    expect([
        'total_items' => $c->totalItems, 'gross_count' => $c->grossCount, 'calculated_count' => $c->calculatedCount,
        'gross_sale_cents' => $c->grossSaleCents, 'gross_cost_cents' => $c->grossCostCents,
        'gross_margin_cents' => $c->grossMarginCents, 'gross_margin_bp' => $c->grossMarginBp,
        'calculated_sale_cents' => $c->calculatedSaleCents, 'estimated_tax_cents' => $c->estimatedTaxCents,
        'calculated_margin_cents' => $c->calculatedMarginCents, 'calculated_margin_bp' => $c->calculatedMarginBp,
        'effective_estimated_tax_bp' => $c->effectiveEstimatedTaxBp,
    ])->toBe($case['expected']);
})->with('consolidated margin cases');

it('recusa entrada inválida, estouro e venda zero na margem', function () {
    expect(fn () => ItemMarginInput::fromStrings('1.005', '1', '1', '0', null))->toThrow(PostSaleException::class)
        ->and(fn () => marginFromFixture(['sale_unit_price' => '0,00', 'quantity' => '1', 'unit_cost' => '1', 'freight' => '0', 'estimated_tax_pct' => null]))->toThrow(PostSaleException::class)
        ->and(fn () => marginFromFixture(['sale_unit_price' => '99999999,99', 'quantity' => '9999999999,999', 'unit_cost' => '1', 'freight' => '0', 'estimated_tax_pct' => null]))->toThrow(PostSaleException::class);
});

it('calcula o total adjudicado conforme o caso', function (array $case) {
    $run = fn () => AwardedTotal::cents(br($case['input']['unit_price']), br($case['input']['quantity']));

    if (isset($case['expected']['error'])) {
        try {
            $run();
            $this->fail('Esperava o erro '.$case['expected']['error']);
        } catch (PostSaleException $e) {
            expect($e->reason)->toBe($case['expected']['error']);
        }

        return;
    }

    expect($run())->toBe($case['expected']['total_cents']);
})->with('awarded total cases');

it('confere a quantidade empenhada conforme o caso', function (array $case) {
    $input = $case['input'];
    $run = fn () => CommitmentArithmetic::remaining(br($input['awarded_quantity']), array_map('br', $input['other_commitments']), br($input['quantity']));

    if (isset($case['expected']['error'])) {
        try {
            $run();
            $this->fail('Esperava o erro '.$case['expected']['error']);
        } catch (PostSaleException $e) {
            expect($e->reason)->toBe($case['expected']['error']);
        }

        return;
    }

    expect($run())->toBe($case['expected']['remaining_milli']);
})->with('commitment quantity cases');

it('soma o valor do empenho com os itens já arredondados e respeita o limite', function () {
    expect(CommitmentArithmetic::noteAmount([2_760_000, 2_100_000]))->toBe(4_860_000);

    expect(fn () => CommitmentArithmetic::noteAmount([AwardedTotal::MAX_CENTS, 1]))->toThrow(PostSaleException::class);
});

it('keeps the pure classes free of database, auth and facades', function () {
    foreach ([AwardedTotal::class, CommitmentArithmetic::class, MarginCalculator::class, ItemMarginInput::class] as $class) {
        $source = file_get_contents((new ReflectionClass($class))->getFileName());

        expect($source)->not->toContain('Illuminate\\')->and($source)->not->toContain('auth(');
    }
});
