<?php

use App\Enums\DocumentStatus;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Document;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->company = Company::factory()->create(['settings' => ['timezone' => 'America/Sao_Paulo']]);
    $this->admin = companyAdminFor($this->company);
});

function docWithValidity(?string $date): Document
{
    return Document::factory()->create(['company_id' => test()->company->id, 'valid_until' => $date]);
}

it('uploads a general document and lists it', function () {
    $this->actingAs($this->admin)->post(route('documents.store'), [
        'name' => 'CND Federal', 'type' => 'tax_certificate', 'valid_until' => '', 'file' => fakePdf('cnd_federal.pdf'),
    ])->assertRedirect(route('documents.index'));

    $document = Document::query()->firstOrFail();
    expect($document->tender_id)->toBeNull()
        ->and($document->valid_until)->toBeNull()
        ->and($document->size)->toBeGreaterThan(0)
        ->and($document->status($this->company))->toBe(DocumentStatus::Valid);

    $this->actingAs($this->admin)->get(route('documents.index'))
        ->assertSee('CND Federal')->assertSee('cnd_federal.pdf')->assertSee('Indeterminada')->assertSee('Válido')
        ->assertSee('O alerta aparece 30 dias antes do vencimento.');
});

it('classifies expired, expiring and valid at the boundaries', function () {
    $this->travelTo(Carbon::parse('2026-11-20 15:00', 'America/Sao_Paulo'));

    expect(docWithValidity('2026-11-19')->status($this->company))->toBe(DocumentStatus::Expired)
        ->and(docWithValidity('2026-11-20')->status($this->company))->toBe(DocumentStatus::Expiring)
        ->and(docWithValidity('2026-12-20')->status($this->company))->toBe(DocumentStatus::Expiring)
        ->and(docWithValidity('2026-12-21')->status($this->company))->toBe(DocumentStatus::Valid)
        ->and(docWithValidity(null)->status($this->company))->toBe(DocumentStatus::Valid);

    $this->actingAs($this->admin);
    expect(Document::query()->expired($this->company)->count())->toBe(1)
        ->and(Document::query()->expiring($this->company)->count())->toBe(2)
        ->and(Document::query()->valid($this->company)->count())->toBe(2)
        ->and(Document::query()->needsAttention($this->company)->count())->toBe(3);

    $this->get(route('documents.index'))->assertSee('Vencido')->assertSee('Vence hoje')->assertSee('Vence em 30 dias')
        ->assertSee('1 documento vencido e 2 vencendo.');
    $this->get(route('documents.index', ['status' => 'expired']))->assertSee('19/11/2026')->assertDontSee('20/11/2026');
    $this->get(route('documents.index', ['status' => 'valid']))->assertSee('21/12/2026')->assertDontSee('19/11/2026');
});

it('uses the company timezone for today (23:30 in São Paulo is already tomorrow in UTC)', function () {
    $document = docWithValidity('2026-11-20');

    $this->travelTo(Carbon::parse('2026-11-20 23:30', 'America/Sao_Paulo'));
    expect(now()->utc()->toDateString())->toBe('2026-11-21')
        ->and($document->status($this->company))->toBe(DocumentStatus::Expiring);

    $this->actingAs($this->admin);
    expect(Document::query()->expired($this->company)->count())->toBe(0);
});

it('reads document_alert_days from the company settings with 30 as default', function () {
    $this->travelTo(Carbon::parse('2026-11-01 12:00', 'America/Sao_Paulo'));
    $document = docWithValidity('2026-11-21');

    expect($this->company->documentAlertDays())->toBe(30)
        ->and($document->status($this->company))->toBe(DocumentStatus::Expiring);

    $this->company->updateSettings(['document_alert_days' => 15]);
    expect($this->company->documentAlertDays())->toBe(15)
        ->and($document->status($this->company))->toBe(DocumentStatus::Valid);

    $this->actingAs($this->admin)->get(route('documents.index'))->assertSee('O alerta aparece 15 dias antes do vencimento.');
});

it('rejects invalid document_alert_days', function (mixed $days) {
    expect(fn () => $this->company->updateSettings(['document_alert_days' => $days]))->toThrow(InvalidArgumentException::class);
})->with([0, 366, '30', -1]);

it('shows the menu counter of expired + expiring and hides it when zero or without view', function () {
    docWithValidity(now()->subDays(2)->toDateString());
    docWithValidity(now()->addDays(5)->toDateString());
    docWithValidity(now()->addDays(200)->toDateString());
    $noDocs = userWithPermissions($this->company, ['suppliers' => ['view']]);
    $empty = Company::factory()->create();
    $emptyAdmin = companyAdminFor($empty);

    $html = $this->actingAs($this->admin)->get('/dashboard')->getContent();
    expect($html)->toContain('<span class="nav-badge">2</span>');

    expect($this->actingAs($noDocs)->get('/dashboard')->getContent())->not->toContain('nav-badge');

    expect($this->actingAs($emptyAdmin)->get('/dashboard')->getContent())->not->toContain('nav-badge');
});

it('replaces the file, deletes the old one and audits it', function () {
    $document = Document::factory()->create(['company_id' => $this->company->id, 'name' => 'FGTS']);
    $oldPath = $document->path;

    $this->actingAs($this->admin)->put(route('documents.update', $document), [
        'name' => 'FGTS', 'type' => 'tax_certificate', 'valid_until' => '2027-01-10', 'file' => fakePdf('crf_fgts_novo.pdf'),
    ])->assertRedirect(route('documents.index'));

    $document->refresh();
    expect($document->path)->not->toBe($oldPath)
        ->and($document->original_name)->toBe('crf_fgts_novo.pdf')
        ->and($document->valid_until->toDateString())->toBe('2027-01-10');
    Storage::disk('local')->assertMissing($oldPath);
    Storage::disk('local')->assertExists($document->path);

    $log = AuditLog::query()->where('action', 'documents.file_replaced')->firstOrFail();
    expect($log->meta['new']['original_name'])->toBe('crf_fgts_novo.pdf');
});

it('keeps the current file when editing without a file', function () {
    $document = Document::factory()->create(['company_id' => $this->company->id]);
    $path = $document->path;

    $this->actingAs($this->admin)->put(route('documents.update', $document), ['name' => 'Novo nome', 'type' => 'legal', 'valid_until' => ''])
        ->assertSessionHasNoErrors();

    expect($document->fresh()->path)->toBe($path)->and($document->fresh()->name)->toBe('Novo nome');
    Storage::disk('local')->assertExists($path);
});

it('deletes the row and the file', function () {
    $document = Document::factory()->create(['company_id' => $this->company->id]);

    $this->actingAs($this->admin)->delete(route('documents.destroy', $document))->assertRedirect(route('documents.index'));

    expect(Document::query()->count())->toBe(0);
    Storage::disk('local')->assertMissing($document->path);
});

it('downloads as an attachment with the original name, no-store and pdf type', function () {
    $document = Document::factory()->create(['company_id' => $this->company->id, 'original_name' => 'cnd federal ç.pdf']);

    $response = $this->actingAs($this->admin)->get(route('documents.download', $document))->assertOk();

    expect($response->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($response->headers->get('Content-Disposition'))->toStartWith('attachment;')
        ->and($response->headers->get('Content-Disposition'))->toContain('cnd federal')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($response->streamedContent())->toStartWith('%PDF-')
        ->and(AuditLog::query()->where('action', 'documents.downloaded')->count())->toBe(1);
});

it('redirects guests to the login on download', function () {
    $document = Document::factory()->create(['company_id' => $this->company->id]);

    $this->get(route('documents.download', $document))->assertRedirect(route('login'));
});

it('validates the validity date', function (string $date) {
    $this->actingAs($this->admin)->post(route('documents.store'), ['name' => 'X', 'type' => 'other', 'valid_until' => $date, 'file' => fakePdf()])
        ->assertSessionHasErrors('valid_until');
})->with(['20/11/2026', '1999-12-31', '2100-01-01', 'amanhã']);
