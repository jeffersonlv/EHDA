<?php

use App\Enums\QuoteStatus;
use App\Models\Company;
use App\Models\Quote;
use App\Services\Quotes\QuoteComparison;
use Illuminate\Support\Collection;
use Tests\TestCase;

uses(TestCase::class);

/*
| M3 — regras do comparativo (plano 2.5, D7) sobre modelos em memória, sem banco nem HTTP.
*/

function cmpCompany(): Company
{
    $company = new Company;
    $company->settings = ['timezone' => 'America/Sao_Paulo'];

    return $company;
}

function cmpQuote(int $number, int $supplier, ?string $price, ?int $lead = 5, ?string $freight = '0.00', ?string $answeredAt = '2026-11-20', string $quantity = '400.000', string $requestedAt = '2026-11-18'): Quote
{
    $quote = new Quote;
    $quote->setRawAttributes([
        'id' => $number, 'number' => $number, 'supplier_id' => $supplier, 'status' => $price === null ? 'awaiting' : 'answered',
        'requested_at' => $requestedAt, 'reference_quantity' => $quantity, 'unit' => 'Galão',
        'price' => $price, 'lead_time_days' => $price === null ? null : $lead, 'freight' => $price === null ? null : $freight,
        'answered_at' => $price === null ? null : $answeredAt,
    ], true);

    return $quote;
}

/** @param  list<Quote>  $quotes */
function cmp(array $quotes, ?string $quantity = '400.000', string $period = 'all'): array
{
    return QuoteComparison::build(new Collection($quotes), $quantity, cmpCompany(), $period);
}

function flags(array $result, string $key): array
{
    return collect($result['rows'])->filter(fn ($r) => $r[$key])->map(fn ($r) => $r['quote']->number)->sort()->values()->all();
}

beforeEach(fn () => $this->travelTo('2026-11-24 12:00:00'));

it('reproduces the prototype: Limpamais lowest price and cost, Hidroclean lowest lead, 3 of 4', function () {
    $result = cmp([
        cmpQuote(234, 1, '11.20', 10, '320.00', '2026-11-18'),
        cmpQuote(235, 2, '11.80', 7, '180.00', '2026-11-19'),
        cmpQuote(233, 3, '12.40', 5, '0.00', '2026-11-20'),
        cmpQuote(241, 4, null, requestedAt: '2026-11-22'),
    ]);

    expect(flags($result, 'lowest_price'))->toBe([234])
        ->and(flags($result, 'lowest_cost'))->toBe([234])
        ->and(flags($result, 'lowest_lead'))->toBe([233])
        ->and($result['best_cost']['total'])->toBe(480000)
        ->and($result['best_cost']['per_unit'])->toBe(1200)
        ->and(collect($result['rows'])->map(fn ($r) => $r['total'])->all())->toBe([480000, 490000, 496000, null])
        ->and([$result['answered'], $result['total'], $result['waiting'], $result['oldest_waiting_days']])->toBe([3, 4, 1, 2])
        ->and(collect($result['rows'])->last()['quote']->number)->toBe(241);
});

it('gives the lowest badge to every tied quote (11.2 equals 11.20)', function () {
    $result = cmp([cmpQuote(1, 1, '11.2', 8), cmpQuote(2, 2, '11.20', 9), cmpQuote(3, 3, '12.00', 8)]);

    expect(flags($result, 'lowest_price'))->toBe([1, 2])
        ->and(flags($result, 'lowest_lead'))->toBe([1, 3]);
});

it('ties on total cost with different price and freight and counts the extras', function () {
    // 11,00 × 400 + 400 = 4.800 ; 11,20 × 400 + 320 = 4.800.
    $result = cmp([cmpQuote(1, 1, '11.00', 5, '400.00'), cmpQuote(2, 2, '11.20', 5, '320.00'), cmpQuote(3, 3, '12.00', 5, '100.00')]);

    expect(flags($result, 'lowest_cost'))->toBe([1, 2])
        ->and($result['best_cost']['rows'])->toHaveCount(2)
        ->and(flags($result, 'lowest_price'))->toBe([1]);
});

it('keeps a quote with unknown freight out of the lowest cost but in lowest price and lead', function () {
    $result = cmp([cmpQuote(1, 1, '10.00', 3, null), cmpQuote(2, 2, '11.00', 9, '0.00')]);

    expect($result['rows'][0]['quote']->number)->toBe(2) // total conhecido primeiro, nulos por último
        ->and(collect($result['rows'])->firstWhere(fn ($r) => $r['quote']->number === 1)['total'])->toBeNull()
        ->and(flags($result, 'lowest_cost'))->toBe([2])
        ->and(flags($result, 'lowest_price'))->toBe([1])
        ->and(flags($result, 'lowest_lead'))->toBe([1])
        ->and(collect($result['rows'])->firstWhere(fn ($r) => $r['quote']->number === 1)['freight_missing'])->toBeTrue();
});

it('has no cost badge nor best cost when every freight is unknown', function () {
    $result = cmp([cmpQuote(1, 1, '10.00', 3, null), cmpQuote(2, 2, '11.00', 9, null)]);

    expect(flags($result, 'lowest_cost'))->toBe([])
        ->and($result['best_cost'])->toBeNull()
        ->and($result['best_lead']['days'])->toBe(3);
});

it('shows no badges with fewer than two answers, but keeps the summary', function () {
    $one = cmp([cmpQuote(1, 1, '10.00', 3, '0.00'), cmpQuote(2, 2, null)]);

    expect(flags($one, 'lowest_price'))->toBe([])->and(flags($one, 'lowest_cost'))->toBe([])->and(flags($one, 'lowest_lead'))->toBe([])
        ->and($one['badges'])->toBeFalse()
        ->and($one['best_cost']['total'])->toBe(400000)
        ->and([$one['answered'], $one['total']])->toBe([1, 2]);

    $none = cmp([cmpQuote(1, 1, null), cmpQuote(2, 2, null, requestedAt: '2026-11-22')]);

    expect($none['best_cost'])->toBeNull()->and($none['best_lead'])->toBeNull()
        ->and([$none['answered'], $none['total'], $none['oldest_waiting_days']])->toBe([0, 2, 6]);
});

it('treats free freight as "Incluso" adding zero', function () {
    $result = cmp([cmpQuote(1, 1, '12.40', 5, '0.00'), cmpQuote(2, 2, '12.50', 5, '0.00')]);

    expect($result['rows'][0]['total'])->toBe(496000)->and($result['rows'][0]['freight_missing'])->toBeFalse();
});

it('computes the cost in exact cents and survives integer overflow', function () {
    $rounded = cmp([cmpQuote(1, 1, '0.33', 5, '0.00', quantity: '3'), cmpQuote(2, 2, '0.34', 5, '0.00', quantity: '3')], '3');
    expect($rounded['rows'][0]['total'])->toBe(99); // 0,333 × 3 do enunciado vira 0,33 × 3 = 0,99 em centavos

    $huge = cmp([cmpQuote(1, 1, '99999999.99', 5, '0.00'), cmpQuote(2, 2, '1.00', 5, '0.00')], '9999999999.999');
    expect(collect($huge['rows'])->firstWhere(fn ($r) => $r['quote']->number === 1)['total'])->toBeNull();
});

it('has no total without a quantity', function () {
    $result = cmp([cmpQuote(1, 1, '10.00'), cmpQuote(2, 2, '11.00')], null);

    expect(collect($result['rows'])->pluck('total')->all())->toBe([null, null])->and($result['best_cost'])->toBeNull();
});

it('flags quotes asked for another quantity than the one compared', function () {
    $result = cmp([cmpQuote(1, 1, '10.00', quantity: '400.000'), cmpQuote(2, 2, '11.00', quantity: '500.000')], '400.000');

    expect(collect($result['rows'])->firstWhere(fn ($r) => $r['quote']->number === 1)['other_quantity'])->toBeFalse()
        ->and(collect($result['rows'])->firstWhere(fn ($r) => $r['quote']->number === 2)['other_quantity'])->toBeTrue();
});

it('keeps only the latest answer of each supplier', function () {
    $result = cmp([
        cmpQuote(1, 1, '9.00', 5, '0.00', '2026-11-01'),
        cmpQuote(2, 1, '12.00', 5, '0.00', '2026-11-10'),
        cmpQuote(3, 2, '11.00', 5, '0.00', '2026-11-10'),
        cmpQuote(4, 2, '13.00', 5, '0.00', '2026-11-10'), // mesmo dia: maior número vence
    ]);

    expect(collect($result['rows'])->pluck('quote.number')->sort()->values()->all())->toBe([2, 4])
        ->and(flags($result, 'lowest_price'))->toBe([2]);
});

it('filters the answers by period on the answer date and always keeps the waiting ones', function () {
    $quotes = [
        cmpQuote(1, 1, '10.00', 5, '0.00', '2026-10-01'),   // 54 dias
        cmpQuote(2, 2, '11.00', 5, '0.00', '2026-11-10'),   // 14 dias
        cmpQuote(3, 3, null, requestedAt: '2026-09-01'),
    ];

    expect(collect(cmp($quotes, '400.000', '30')['rows'])->pluck('quote.number')->sort()->values()->all())->toBe([2, 3])
        ->and(collect(cmp($quotes, '400.000', '60')['rows'])->pluck('quote.number')->sort()->values()->all())->toBe([1, 2, 3])
        ->and(count(cmp($quotes, '400.000', 'all')['rows']))->toBe(3);
});

it('counts the waiting days on the local day of the company (turn of the day)', function () {
    $quotes = [cmpQuote(1, 1, null, requestedAt: '2026-11-22'), cmpQuote(2, 2, '10.00')];

    $this->travelTo('2026-11-25 01:30:00'); // 24/11 22:30 em São Paulo
    expect(cmp($quotes)['oldest_waiting_days'])->toBe(2);

    $this->travelTo('2026-11-25 03:30:00'); // 25/11 00:30 em São Paulo
    expect(cmp($quotes)['oldest_waiting_days'])->toBe(3);
});

it('has a status enum with warning and success tones, never brand', function () {
    expect(QuoteStatus::Awaiting->tone())->toBe('warning')->and(QuoteStatus::Answered->tone())->toBe('success');
});
