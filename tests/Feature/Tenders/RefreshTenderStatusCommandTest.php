<?php

use App\Enums\TenderItemResult;
use App\Enums\TenderStatus;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Tender;
use App\Models\TenderItem;
use App\Services\Tenders\TenderStatusUpdater;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;

/*
| M2 — comando agendado do ADR-0004 (plano 5.2). Sem actingAs: o comando usa forCompany().
*/

function statusOf(Tender $tender): TenderStatus
{
    return Tender::withoutGlobalScopes()->findOrFail($tender->id)->status;
}

beforeEach(function () {
    $this->company = Company::factory()->create();
    $this->company->updateSettings(['timezone' => 'America/Sao_Paulo']);
});

it('marks the tender as pending exactly at the session instant (<=)', function () {
    // Sessão 09:00 em São Paulo = 12:00 UTC.
    $tender = tenderFor($this->company, 2, ['session_at' => '2026-12-09 12:00:00']);

    $this->travelTo(CarbonImmutable::parse('2026-12-09 11:59:59', 'UTC'));
    $this->artisan('ehda:refresh-tender-status')->expectsOutput('Editais marcados como pendentes: 0')->assertSuccessful();
    expect(statusOf($tender))->toBe(TenderStatus::Scheduled);

    $this->travelTo(CarbonImmutable::parse('2026-12-09 12:00:00', 'UTC'));
    $this->artisan('ehda:refresh-tender-status')->expectsOutput('Editais marcados como pendentes: 1')->assertSuccessful();
    $fresh = Tender::withoutGlobalScopes()->find($tender->id);
    expect($fresh->status)->toBe(TenderStatus::Pending)->and($fresh->status_pending)->toBeTrue();
});

it('is idempotent: the second run changes nothing and audits nothing', function () {
    $tender = tenderFor($this->company, 1, ['session_at' => now()->subMinute()]);

    $this->artisan('ehda:refresh-tender-status')->expectsOutput('Editais marcados como pendentes: 1');
    $updatedAt = Tender::withoutGlobalScopes()->find($tender->id)->updated_at;
    $this->travel(5)->minutes();
    $this->artisan('ehda:refresh-tender-status')->expectsOutput('Editais marcados como pendentes: 0');

    expect(AuditLog::where('action', 'tenders.status_changed')->count())->toBe(1)
        ->and(Tender::withoutGlobalScopes()->find($tender->id)->updated_at->equalTo($updatedAt))->toBeTrue();
});

it('handles two companies in two timezones and audits each with its company and no user', function () {
    $manaus = Company::factory()->create();
    $manaus->updateSettings(['timezone' => 'America/Manaus']);
    // "10:00" digitado em cada empresa: SP = 13:00 UTC, Manaus = 14:00 UTC.
    $a = tenderFor($this->company, 1, ['session_at' => '2026-12-09 13:00:00']);
    $b = tenderFor($manaus, 1, ['session_at' => '2026-12-09 14:00:00']);

    $this->travelTo(CarbonImmutable::parse('2026-12-09 13:30:00', 'UTC'));
    $this->artisan('ehda:refresh-tender-status')->expectsOutput('Editais marcados como pendentes: 1');
    expect(statusOf($a))->toBe(TenderStatus::Pending)->and(statusOf($b))->toBe(TenderStatus::Scheduled);

    $this->travelTo(CarbonImmutable::parse('2026-12-09 14:00:00', 'UTC'));
    $this->artisan('ehda:refresh-tender-status')->expectsOutput('Editais marcados como pendentes: 1');
    expect(statusOf($b))->toBe(TenderStatus::Pending);

    $logs = AuditLog::where('action', 'tenders.status_changed')->orderBy('id')->get();
    expect($logs->pluck('company_id')->all())->toBe([$this->company->id, $manaus->id])
        ->and($logs->pluck('user_id')->unique()->all())->toBe([null])
        ->and($logs->first()->meta)->toBe(['from' => 'scheduled', 'to' => 'pending', 'trigger' => 'job']);
});

it('derives won, partially won or lost when all items already have a result', function (array $results, TenderStatus $expected) {
    $tender = tenderFor($this->company, 0, ['session_at' => now()->subHour()]);
    foreach ($results as $i => $result) {
        TenderItem::factory()->forTender($tender)->result($result)->create(['number' => $i + 1]);
    }

    $this->artisan('ehda:refresh-tender-status')->assertSuccessful();
    expect(statusOf($tender))->toBe($expected);
})->with([
    'won' => [[TenderItemResult::Won], TenderStatus::Won],
    'partially' => [[TenderItemResult::Won, TenderItemResult::Lost], TenderStatus::PartiallyWon],
    'lost' => [[TenderItemResult::Lost], TenderStatus::Lost],
]);

it('does not touch pending, won, lost or future tenders', function () {
    $pending = tenderFor($this->company, 1, ['session_at' => now()->subDay(), 'status' => TenderStatus::Pending, 'status_pending' => true]);
    $won = tenderFor($this->company, 0, ['session_at' => now()->subDay(), 'status' => TenderStatus::Won]);
    $lost = tenderFor($this->company, 0, ['session_at' => now()->subDay(), 'status' => TenderStatus::Lost]);
    $future = tenderFor($this->company, 1, ['session_at' => now()->addMinute()]);

    $this->artisan('ehda:refresh-tender-status')->expectsOutput('Editais marcados como pendentes: 0');

    expect(statusOf($pending))->toBe(TenderStatus::Pending)
        ->and(statusOf($won))->toBe(TenderStatus::Won)
        ->and(statusOf($lost))->toBe(TenderStatus::Lost)
        ->and(statusOf($future))->toBe(TenderStatus::Scheduled)
        ->and(AuditLog::where('action', 'tenders.status_changed')->count())->toBe(0);
});

it('re-reads the condition under lock: a session postponed after selection is not marked', function () {
    $tender = tenderFor($this->company, 1, ['session_at' => now()->subMinute()]);

    // O updater só é chamado se a releitura ainda casar; simula o adiamento antes da trava.
    $this->mock(TenderStatusUpdater::class, function ($mock) {
        $mock->shouldReceive('refresh')->never();
    });
    Tender::withoutGlobalScopes()->whereKey($tender->id)->update(['session_at' => now()->addDay()]);

    $this->artisan('ehda:refresh-tender-status')->expectsOutput('Editais marcados como pendentes: 0');
    expect(statusOf($tender))->toBe(TenderStatus::Scheduled);
});

it('keeps going when one tender fails', function () {
    $first = tenderFor($this->company, 1, ['session_at' => now()->subMinutes(2)]);
    $second = tenderFor($this->company, 1, ['session_at' => now()->subMinute()]);
    $real = app(TenderStatusUpdater::class);

    $this->mock(TenderStatusUpdater::class, function ($mock) use ($first, $real) {
        $mock->shouldReceive('refresh')->andReturnUsing(function (Tender $tender, $now, $trigger) use ($first, $real) {
            if ($tender->id === $first->id) {
                throw new RuntimeException('falha simulada');
            }

            return $real->refresh($tender, $now, $trigger);
        });
    });

    $this->artisan('ehda:refresh-tender-status')->expectsOutput('Editais marcados como pendentes: 1')->assertSuccessful();
    expect(statusOf($first))->toBe(TenderStatus::Scheduled)->and(statusOf($second))->toBe(TenderStatus::Pending);
});

it('is scheduled every minute without overlapping, before queue:work', function () {
    $events = collect(app(Schedule::class)->events());
    $commands = $events->map(fn ($e) => $e->command)->values();
    $refresh = $commands->search(fn ($c) => str_contains((string) $c, 'ehda:refresh-tender-status'));
    $queue = $commands->search(fn ($c) => str_contains((string) $c, 'queue:work'));

    expect($refresh)->not->toBeFalse()
        ->and($refresh)->toBeLessThan($queue)
        ->and($events[$refresh]->expression)->toBe('* * * * *')
        ->and($events[$refresh]->withoutOverlapping)->toBeTrue();
});

it('never removes the company scope in the command', function () {
    expect(file_get_contents(app_path('Console/Commands/RefreshTenderStatus.php')))->not->toContain('withoutGlobalScope');
});
