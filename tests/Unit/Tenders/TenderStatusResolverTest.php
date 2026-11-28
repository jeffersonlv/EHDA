<?php

use App\Enums\TenderItemResult as R;
use App\Enums\TenderStatus as S;
use App\Services\Tenders\TenderStatusResolver;

/*
| M2 — tabela 2.6 do plano (ADR-0004/0010): todas as combinações.
*/

it('derives the tender status from the item results and the session', function (array $results, bool $passed, S $expected) {
    expect(TenderStatusResolver::derive($results, $passed))->toBe($expected);
})->with([
    'no items, before the session' => [[], false, S::Scheduled],
    'no items, after the session' => [[], true, S::Pending],
    'one pending, before' => [[R::Pending], false, S::Scheduled],
    'one pending, after' => [[R::Pending], true, S::Pending],
    'one won' => [[R::Won], false, S::Won],
    'one lost' => [[R::Lost], true, S::Lost],
    'one disqualified' => [[R::Disqualified], true, S::Lost],
    'one ineligible' => [[R::Ineligible], true, S::Lost],
    'one challenged' => [[R::Challenged], true, S::Lost],
    'all won' => [[R::Won, R::Won, R::Won], true, S::Won],
    'won + lost' => [[R::Won, R::Lost], true, S::PartiallyWon],
    'won + pending, before' => [[R::Won, R::Pending], false, S::Scheduled],
    'won + pending, after' => [[R::Won, R::Pending], true, S::Pending],
    'all challenged' => [[R::Challenged, R::Challenged], true, S::Lost],
    'lost + disqualified + ineligible' => [[R::Lost, R::Disqualified, R::Ineligible], true, S::Lost],
    'many items, one won' => [[...array_fill(0, 50, R::Lost), R::Won], true, S::PartiallyWon],
    'string values' => [['won', 'lost'], true, S::PartiallyWon],
]);
