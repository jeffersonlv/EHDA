<?php

use App\Enums\TenderStatus;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Document;
use App\Models\Product;
use App\Models\PublicBody;
use App\Models\Tender;
use App\Models\TenderItem;
use Illuminate\Support\Facades\Storage;

/*
| M2 — datas, fuso, horário de verão e sessão no passado (plano 5.3 + resposta P1 do diretor).
*/

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(now('UTC')->setDate(2026, 11, 28)->setTime(15, 0));
    $this->company = Company::factory()->create();
    $this->company->updateSettings(['timezone' => 'America/Sao_Paulo']);
    $this->publicBody = PublicBody::factory()->create(['company_id' => $this->company->id]);
    $this->product = Product::factory()->create(['company_id' => $this->company->id]);
    $this->admin = companyAdminFor($this->company);
});

it('stores 09/12/2026 23:30 São Paulo as 2026-12-10 02:30 UTC and shows it local everywhere', function () {
    $this->actingAs($this->admin)->post(route('tenders.store'), tenderPayload($this->publicBody, [$this->product], [
        'number' => 'PE 909/2026', 'session_date' => '2026-12-09', 'session_time' => '23:30',
    ]))->assertSessionHasNoErrors();

    $tender = Tender::withoutGlobalScopes()->sole();
    expect($tender->getRawOriginal('session_at'))->toBe('2026-12-10 02:30:00');

    $this->actingAs($this->admin)->get(route('tenders.show', $tender))->assertSee('09/12/2026 · 23:30');
    $this->actingAs($this->admin)->get(route('tenders.index'))->assertSee('09/12/2026 23:30')->assertSee('Sessão em 09/12');
    $csv = $this->actingAs($this->admin)->get(route('tenders.export'))->streamedContent();
    expect($csv)->toContain('"09/12/2026 23:30";America/Sao_Paulo');

    $log = AuditLog::where('action', 'tenders.created')->sole();
    expect($log->meta['attributes']['session_at'])->toBe('2026-12-10T02:30:00+00:00');
});

it('shows the same instant in the local time of another company and keeps it when the timezone changes (P8)', function () {
    $tender = tenderFor($this->company, 1, ['session_at' => '2026-12-10 02:30:00']);

    $this->actingAs($this->admin)->get(route('tenders.show', $tender))->assertSee('09/12/2026 · 23:30');

    $this->company->updateSettings(['timezone' => 'America/Manaus']);
    $this->actingAs($this->admin->fresh())->get(route('tenders.show', $tender))->assertSee('09/12/2026 · 22:30');
    expect(Tender::withoutGlobalScopes()->find($tender->id)->getRawOriginal('session_at'))->toBe('2026-12-10 02:30:00');
});

it('filters "this month" and "next 7 days" by local days and "custom" including the whole last day', function () {
    $this->travelTo(now('UTC')->setDate(2027, 1, 1)->setTime(2, 30)); // 31/12/2026 23:30 em São Paulo
    tenderFor($this->company, 1, ['number' => 'PE DEZ', 'session_at' => '2027-01-01 02:30:00']); // 31/12 23:30 local
    tenderFor($this->company, 1, ['number' => 'PE JAN', 'session_at' => '2027-01-01 03:30:00']); // 01/01 00:30 local
    tenderFor($this->company, 1, ['number' => 'PE SETE', 'session_at' => '2027-01-08 02:59:00']); // 07/01 23:59 local
    tenderFor($this->company, 1, ['number' => 'PE OITO', 'session_at' => '2027-01-09 03:00:00']); // 09/01 00:00 local

    $this->actingAs($this->admin)->get(route('tenders.index', ['period' => 'this_month']))
        ->assertSee('PE DEZ')->assertDontSee('PE JAN');
    $this->actingAs($this->admin)->get(route('tenders.index', ['period' => 'next7']))
        ->assertSee('PE DEZ')->assertSee('PE JAN')->assertSee('PE SETE')->assertDontSee('PE OITO');
    $this->actingAs($this->admin)->get(route('tenders.index', ['period' => 'custom', 'from' => '2027-01-01', 'to' => '2027-01-07']))
        ->assertDontSee('PE DEZ')->assertSee('PE JAN')->assertSee('PE SETE')->assertDontSee('PE OITO');
    // Datas sem escolher o período valem como "Personalizado".
    $this->actingAs($this->admin)->get(route('tenders.index', ['to' => '2026-12-31']))
        ->assertSee('PE DEZ')->assertDontSee('PE JAN');
});

it('refuses a nonexistent DST time and keeps the first occurrence of an ambiguous one (New York)', function () {
    $this->travelTo(now('UTC')->setDate(2027, 1, 10));
    $this->company->updateSettings(['timezone' => 'America/New_York']);
    $admin = $this->admin->fresh();

    $this->actingAs($admin)->post(route('tenders.store'), tenderPayload($this->publicBody, [$this->product], ['session_date' => '2027-03-14', 'session_time' => '02:30']))
        ->assertSessionHasErrors(['session_time' => 'Esse horário não existe no fuso da empresa (mudança de horário de verão).']);

    $this->actingAs($admin)->post(route('tenders.store'), tenderPayload($this->publicBody, [$this->product], ['session_date' => '2027-11-07', 'session_time' => '01:30']))
        ->assertSessionHasNoErrors();
    expect(Tender::withoutGlobalScopes()->sole()->getRawOriginal('session_at'))->toBe('2027-11-07 05:30:00');
});

it('marks at the right UTC instant a session at 02:00 the day after DST starts', function () {
    $this->company->updateSettings(['timezone' => 'America/New_York']);
    $tender = tenderFor($this->company, 1, ['number' => 'NY 1', 'session_at' => '2027-03-15 06:00:00']); // 15/03 02:00 EDT

    $this->travelTo(now('UTC')->setDate(2027, 3, 15)->setTime(5, 59, 59));
    $this->artisan('ehda:refresh-tender-status')->assertSuccessful();
    expect(Tender::withoutGlobalScopes()->find($tender->id)->status)->toBe(TenderStatus::Scheduled);

    $this->travelTo(now('UTC')->setDate(2027, 3, 15)->setTime(6, 0, 0));
    $this->artisan('ehda:refresh-tender-status')->assertSuccessful();
    expect(Tender::withoutGlobalScopes()->find($tender->id)->status)->toBe(TenderStatus::Pending);
});

it('warns and requires confirmation for a past session, then creates the tender as pending (P1)', function () {
    $payload = tenderPayload($this->publicBody, [$this->product], ['session_date' => '2026-11-27', 'session_time' => '09:00']);

    $this->actingAs($this->admin)->post(route('tenders.store'), $payload)
        ->assertSessionHasErrors(['session_date' => 'A data da sessão já passou; o edital entra como pendente de resultado. Marque a confirmação para salvar.']);
    expect(Tender::withoutGlobalScopes()->count())->toBe(0);

    // A tela de volta mostra o aviso e a caixa de confirmação.
    $this->actingAs($this->admin)->get(route('tenders.create'))->assertSee('confirm_past_session', false);

    $this->actingAs($this->admin)->post(route('tenders.store'), $payload + ['confirm_past_session' => '1'])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status', 'Edital cadastrado como Pendente: a sessão já ocorreu; informe o resultado dos itens.');

    $tender = Tender::withoutGlobalScopes()->sole();
    expect($tender->status)->toBe(TenderStatus::Pending)
        ->and($tender->status_pending)->toBeTrue()
        ->and(AuditLog::where('action', 'tenders.status_changed')->sole()->meta)->toBe(['from' => 'scheduled', 'to' => 'pending', 'trigger' => 'user']);

    $this->actingAs($this->admin)->get(route('tenders.show', $tender))->assertSee('A sessão ocorreu em 27/11/2026 às 09:00.');
});

it('edits other fields of a tender whose session passed without confirmation, but asks again when the date changes', function () {
    $tender = tenderFor($this->company, 0, ['session_at' => '2026-11-20 12:00:00', 'status' => TenderStatus::Pending, 'status_pending' => true]);
    $item = TenderItem::factory()->forTender($tender)->create(['number' => 1, 'product_id' => $this->product->id]);
    $items = [['uuid' => $item->uuid, 'number' => 1, 'product' => $this->product->uuid, 'quantity' => '10']];
    $base = ['public_body' => $this->publicBody->uuid, 'number' => $tender->number];
    $tender->forceFill(['public_body_id' => $this->publicBody->id])->save();

    $this->actingAs($this->admin)->put(route('tenders.update', $tender), tenderPayload($this->publicBody, $items, $base + ['session_date' => '2026-11-20', 'session_time' => '09:00', 'object' => 'Novo objeto']))
        ->assertSessionHasNoErrors();

    $this->actingAs($this->admin)->put(route('tenders.update', $tender), tenderPayload($this->publicBody, $items, $base + ['session_date' => '2026-11-19', 'session_time' => '09:00']))
        ->assertSessionHasErrors('session_date');

    $this->actingAs($this->admin)->put(route('tenders.update', $tender), tenderPayload($this->publicBody, $items, $base + ['session_date' => '2026-11-19', 'session_time' => '09:00', 'confirm_past_session' => '1']))
        ->assertSessionHasNoErrors();
    expect(Tender::withoutGlobalScopes()->find($tender->id)->getRawOriginal('session_at'))->toBe('2026-11-19 12:00:00');
});

it('accepts now + 1 minute without confirmation, as scheduled', function () {
    $local = now('America/Sao_Paulo')->addMinute();

    $this->actingAs($this->admin)->post(route('tenders.store'), tenderPayload($this->publicBody, [$this->product], [
        'session_date' => $local->format('Y-m-d'), 'session_time' => $local->format('H:i'),
    ]))->assertSessionHasNoErrors();

    expect(Tender::withoutGlobalScopes()->sole()->status)->toBe(TenderStatus::Scheduled);
});

it('alerts by the LOCAL session date: valid until the session day does not alert, the day before does', function () {
    $tender = tenderFor($this->company, 1, ['session_at' => '2026-12-10 02:30:00']); // 09/12 23:30 SP
    $sameDay = Document::factory()->create(['company_id' => $this->company->id, 'name' => 'Vale até 09/12', 'valid_until' => '2026-12-09']);
    $dayBefore = Document::factory()->create(['company_id' => $this->company->id, 'name' => 'Vale até 08/12', 'valid_until' => '2026-12-08']);
    $indefinite = Document::factory()->indefinite()->create(['company_id' => $this->company->id, 'name' => 'Sem validade']);
    $tender->generalDocuments()->attach([$sameDay->id, $dayBefore->id, $indefinite->id], ['company_id' => $this->company->id]);

    expect($sameDay->expiresBefore('2026-12-09'))->toBeFalse()
        ->and($dayBefore->expiresBefore('2026-12-09'))->toBeTrue()
        ->and($indefinite->expiresBefore('2026-12-09'))->toBeFalse();

    $this->actingAs($this->admin)->get(route('tenders.documents.index', $tender))
        ->assertSee('1 documento vence antes da sessão de 09/12/2026.');
});
