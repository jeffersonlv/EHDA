<?php

use App\Support\Finance\BillingCycle;
use App\Support\Finance\CashProjection;
use App\Support\Finance\ChurnRate;
use App\Support\Finance\ExpenseRecurrence;
use App\Support\Finance\MrrMovements;
use App\Support\Finance\NetResult;
use App\Support\Finance\Projection;
use Carbon\CarbonImmutable;

/*
| A06: as contas do financeiro batem com a fixture gerada pelo diretor (tests/Fixtures/finance-cases.json),
| que foi calculada à parte, em Python, com Decimal e arredondamento meio para cima.
*/

function financeCases(): array
{
    return json_decode(file_get_contents(base_path('tests/Fixtures/finance-cases.json')), true, 512, JSON_THROW_ON_ERROR);
}

it('mensalizes every billing cycle with half-up rounding (RF1)', function () {
    foreach (financeCases()['mrr_normalization'] as $case) {
        expect(BillingCycle::monthlyCents($case['amount_cents'], $case['cycle']))
            ->toBe($case['expected'], json_encode($case));
    }
});

it('computes the net result as gross minus fees, tax and expenses (RF11, RF12)', function () {
    foreach (financeCases()['net_result'] as $case) {
        $result = NetResult::compute($case['gross_cents'], $case['fee_cents'], $case['rate_bp'], $case['expense_cents']);

        expect($result['tax'])->toBe($case['expected_tax_cents'], json_encode($case))
            ->and($result['net'])->toBe($case['expected_net_cents'], json_encode($case));
    }
});

it('places each recurring expense in the right months, clamping day 29-31 (RF13)', function () {
    foreach (financeCases()['expense_recurrence'] as $case) {
        $date = ExpenseRecurrence::occurrenceIn(
            CarbonImmutable::parse($case['incurred_on'], 'UTC'),
            $case['recurrence'],
            $case['recurs_until'] ? CarbonImmutable::parse($case['recurs_until'], 'UTC') : null,
            $case['month'],
        );

        expect($date?->toDateString())->toBe($case['expected_date'], json_encode($case));
    }
});

it('projects the same series for the same input (RF7)', function () {
    foreach (financeCases()['projection'] as $case) {
        $series = Projection::series($case['start_mrr_cents'], $case['churn_bp'], $case['new_per_month'], $case['ticket_cents'], $case['months']);

        expect($series)->toBe($case['expected_series'], json_encode($case));
        expect(Projection::series($case['start_mrr_cents'], $case['churn_bp'], $case['new_per_month'], $case['ticket_cents'], $case['months']))->toBe($series);
    }
});

it('classifies MRR movements and closes them with the MRR change (RF4)', function () {
    $case = financeCases()['mrr_movements'];
    $totals = MrrMovements::summarize($case['subscriptions']);

    expect($totals['new'])->toBe($case['expected_totals']['new'])
        ->and($totals['expansion'])->toBe($case['expected_totals']['expansion'])
        ->and($totals['contraction'])->toBe($case['expected_totals']['contraction'])
        ->and($totals['churn'])->toBe($case['expected_totals']['churn'])
        ->and($totals['delta'])->toBe($case['expected_delta'])
        ->and($totals['new'] + $totals['expansion'] + $totals['contraction'] + $totals['churn'])->toBe($totals['delta']);
});

it('returns zero churn on an empty base instead of dividing by zero (case 5)', function () {
    foreach (financeCases()['churn_rates'] as $case) {
        expect(ChurnRate::bp($case['lost_count'], $case['start_count']))->toBe($case['expected_count_bp'])
            ->and(ChurnRate::bp($case['lost_mrr'], $case['start_mrr']))->toBe($case['expected_mrr_bp']);
    }
});

it('projects cash on the renewal dates of each billing cycle (A06b)', function () {
    foreach (financeCases()['cash_projection'] as $case) {
        $series = CashProjection::series($case['contracts'], $case['from_month'], $case['months']);

        expect($series)->toBe($case['expected_series'], json_encode($case));
    }
});
