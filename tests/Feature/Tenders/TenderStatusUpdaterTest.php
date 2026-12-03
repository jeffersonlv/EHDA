<?php

use App\Enums\TenderItemResult;
use App\Enums\TenderStatus;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Tender;
use App\Models\TenderItem;
use App\Services\Tenders\TenderService;
use App\Services\Tenders\TenderStatusUpdater;
use Carbon\CarbonImmutable;

/*
| M2 — TenderStatusUpdater (plano 5.4): único ponto que grava status/status_pending.
*/

beforeEach(function () {
    $this->company = Company::factory()->create();
    $this->updater = app(TenderStatusUpdater::class);
});

function refreshed(Tender $tender): Tender
{
    return Tender::withoutGlobalScopes()->findOrFail($tender->id);
}

it('keeps status_pending equal to status = pending after every refresh', function (array $results, bool $passed, TenderStatus $expected) {
    $tender = tenderFor($this->company, 0, ['session_at' => $passed ? now()->subDay() : now()->addDay()]);
    foreach ($results as $i => $result) {
        TenderItem::factory()->forTender($tender)->result($result)->create(['number' => $i + 1]);
    }

    $this->updater->refresh($tender, CarbonImmutable::now('UTC'), 'job');
    $fresh = refreshed($tender);

    expect($fresh->status)->toBe($expected)
        ->and($fresh->status_pending)->toBe($expected === TenderStatus::Pending);
})->with([
    'pending after the session' => [[TenderItemResult::Pending], true, TenderStatus::Pending],
    'pending before the session' => [[TenderItemResult::Pending], false, TenderStatus::Scheduled],
    'all won' => [[TenderItemResult::Won, TenderItemResult::Won], true, TenderStatus::Won],
    'partially won' => [[TenderItemResult::Won, TenderItemResult::Lost], true, TenderStatus::PartiallyWon],
    'lost' => [[TenderItemResult::Lost, TenderItemResult::Ineligible], true, TenderStatus::Lost],
]);

it('writes and audits only when the status changes', function () {
    $tender = tenderFor($this->company, 1, ['session_at' => now()->addDay()]);
    $updatedAt = refreshed($tender)->updated_at;

    expect($this->updater->refresh($tender, CarbonImmutable::now('UTC')))->toBeFalse()
        ->and(AuditLog::where('action', 'tenders.status_changed')->count())->toBe(0)
        ->and(refreshed($tender)->updated_at->equalTo($updatedAt))->toBeTrue();

    expect($this->updater->refresh($tender, CarbonImmutable::now('UTC')->addDays(2), 'user'))->toBeTrue();
    $log = AuditLog::where('action', 'tenders.status_changed')->sole();

    expect($log->meta)->toBe(['from' => 'scheduled', 'to' => 'pending', 'trigger' => 'user'])
        ->and($log->company_id)->toBe($this->company->id)
        ->and($log->subject_id)->toBe($tender->id);
});

it('moves a pending tender back to scheduled when the session is postponed, and forward when moved to the past', function () {
    $user = companyAdminFor($this->company);
    $tender = tenderFor($this->company, 1, ['session_at' => now()->subDay()->startOfHour(), 'status' => TenderStatus::Pending, 'status_pending' => true]);
    $item = TenderItem::withoutGlobalScopes()->where('tender_id', $tender->id)->sole();
    $this->actingAs($user);
    $tender = Tender::query()->findOrFail($tender->id);
    $data = fn (CarbonImmutable $at) => [
        'public_body' => $tender->publicBody->uuid, 'number' => $tender->number, 'uasg' => $tender->uasg, 'object' => null, 'portal' => null, 'clarification' => null,
        'session_at' => $at, 'items' => [['uuid' => $item->uuid, 'number' => 1, 'product' => $item->product->uuid, 'quantity' => '10', 'unit' => 'Unidade']],
    ];

    app(TenderService::class)->save($tender, $data(CarbonImmutable::now('UTC')->addDays(5)), $user);
    expect(refreshed($tender)->status)->toBe(TenderStatus::Scheduled)->and(refreshed($tender)->status_pending)->toBeFalse();

    // Via serviço (sem a regra do formulário): antecipar para o passado → pendente.
    app(TenderService::class)->save($tender, $data(CarbonImmutable::now('UTC')->subHour()), $user);
    expect(refreshed($tender)->status)->toBe(TenderStatus::Pending)->and(refreshed($tender)->status_pending)->toBeTrue();
});

it('exposes the counts "N of M with result", "won X of Y" and the challenged badge', function () {
    $tender = tenderFor($this->company, 0, ['session_at' => now()->subDays(10), 'status' => TenderStatus::Lost]);
    TenderItem::factory()->forTender($tender)->result(TenderItemResult::Challenged)->create(['number' => 1]);
    TenderItem::factory()->forTender($tender)->result(TenderItemResult::Challenged)->create(['number' => 2]);
    $partial = tenderFor($this->company, 0, ['session_at' => now()->subDays(10), 'status' => TenderStatus::PartiallyWon]);
    TenderItem::factory()->forTender($partial)->result(TenderItemResult::Won)->create(['number' => 1]);
    TenderItem::factory()->forTender($partial)->result(TenderItemResult::Lost)->create(['number' => 2]);
    TenderItem::factory()->forTender($partial)->result(TenderItemResult::Won)->create(['number' => 3]);

    $this->actingAs(companyAdminFor($this->company));
    $rows = Tender::query()->withResultCounts()->get()->keyBy('id');

    expect($rows[$tender->id]->isChallenged())->toBeTrue()
        ->and($rows[$tender->id]->statusLabel())->toBe('Impugnado')
        ->and($rows[$partial->id]->isChallenged())->toBeFalse()
        ->and($rows[$partial->id]->won_items_count)->toBe(2)
        ->and($rows[$partial->id]->items_count)->toBe(3)
        ->and($rows[$partial->id]->informed_items_count)->toBe(3)
        ->and(Tender::query()->challenged()->pluck('id')->all())->toBe([$tender->id]);

    $this->get(route('tenders.index', ['period' => 'all']))->assertSee('Venceu 2 de 3 itens')->assertSee('2 venceu · 1 perdeu')->assertSee('2 impugnados');
});
