<?php

use App\Enums\DocumentStatus;
use App\Models\Company;
use App\Models\Document;
use Database\Seeders\DemoPdf;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/*
| QA (M1): upload (limites pelo HTTP, MIME trocado, extensão maiúscula, troca de
| arquivo inválida), download com nomes difíceis e situação de validade no fuso
| da empresa na virada do dia (status, filtros, faixa e contador do menu juntos).
*/

beforeEach(function () {
    Storage::fake('local');
    $this->company = Company::factory()->create();
    $this->admin = companyAdminFor($this->company);
});

function m1qaPdfOfSize(int $bytes, string $name = 'doc.pdf'): UploadedFile
{
    $pdf = DemoPdf::make('x');

    return UploadedFile::fake()->createWithContent($name, $pdf.str_repeat(' ', $bytes - strlen($pdf)));
}

function m1qaSetCompany(Company $company, array $settings): void
{
    $company->forceFill(['settings' => array_merge($company->settings ?? [], $settings)])->save();
}

// --- Upload ---

it('accepts exactly 10 MB and refuses 10 MB + 1 byte through the HTTP route', function () {
    $this->actingAs($this->admin)->post(route('documents.store'), ['name' => 'Limite', 'type' => 'financial', 'file' => m1qaPdfOfSize(10 * 1024 * 1024)])
        ->assertSessionHasNoErrors();

    $this->actingAs($this->admin)->post(route('documents.store'), ['name' => 'Passou', 'type' => 'financial', 'file' => m1qaPdfOfSize(10 * 1024 * 1024 + 1)])
        ->assertSessionHasErrors('file');

    expect(Document::query()->pluck('name')->all())->toBe(['Limite'])
        ->and(Storage::disk('local')->allFiles())->toHaveCount(1);
});

it('decides by the content, not by the MIME the browser sent', function (string $clientMime) {
    // UploadedFile "real" (não o fake do Laravel, que devolve o MIME informado em getMimeType()).
    $tmp = tempnam(sys_get_temp_dir(), 'qa');
    file_put_contents($tmp, DemoPdf::make('x'));
    $file = new UploadedFile($tmp, 'certidao.pdf', $clientMime, null, true);

    $this->actingAs($this->admin)->post(route('documents.store'), ['name' => 'Real', 'type' => 'other', 'file' => $file])
        ->assertSessionHasNoErrors();

    @unlink($tmp);
    expect(Document::query()->count())->toBe(1);
})->with(['text/plain', 'application/octet-stream', 'image/png']);

it('refuses an HTML/JS file sent with the PDF MIME and a .pdf name', function () {
    $file = UploadedFile::fake()->createWithContent('fatura.pdf', "<!DOCTYPE html><script>fetch('/x')</script>")->mimeType('application/pdf');

    $this->actingAs($this->admin)->post(route('documents.store'), ['name' => 'Ataque', 'type' => 'other', 'file' => $file])
        ->assertSessionHasErrors('file');

    expect(Storage::disk('local')->allFiles())->toBe([]);
});

it('accepts a real PDF whose extension is in upper case (.PDF, common from scanners)', function () {
    $file = UploadedFile::fake()->createWithContent('DIGITALIZADO.PDF', DemoPdf::make('x'));

    $this->actingAs($this->admin)->post(route('documents.store'), ['name' => 'Scanner', 'type' => 'other', 'file' => $file])
        ->assertSessionHasNoErrors();

    expect(Document::query()->firstOrFail()->path)->toEndWith('.pdf');
});

it('never builds the stored path from a hostile client name', function (string $clientName) {
    $this->actingAs($this->admin)->post(route('documents.store'), ['name' => 'Doc', 'type' => 'other', 'file' => fakePdf($clientName)])
        ->assertSessionHasNoErrors();

    $document = Document::query()->firstOrFail();

    expect($document->path)->toMatch('#^companies/'.$this->company->uuid.'/documents/[0-9a-f-]{36}\.pdf$#')
        ->and($document->original_name)->not->toContain('/')->not->toContain('\\')->not->toContain('..'.DIRECTORY_SEPARATOR)
        ->and($document->original_name)->toEndWith('.pdf')
        ->and(Storage::disk('local')->allFiles())->toBe([$document->path]);

    // O download continua funcionando com o nome saneado.
    $this->actingAs($this->admin)->get(route('documents.download', $document))->assertOk()->assertDownload();
})->with([
    'nested traversal' => ['....//....//etc/passwd.pdf'],
    'url-encoded traversal' => ['%2e%2e%2f%2e%2e%2fsecret.pdf'],
    'windows drive' => ['C:\\Windows\\system32\\x.pdf'],
    'rtl override' => ["fatura\u{202E}fdp.exe.pdf"],
    'only dots' => ['...pdf'],
    'quotes and semicolon' => ['a";b=c.pdf'],
]);

it('keeps the old file and the old data when a replacement file is invalid', function () {
    $this->actingAs($this->admin)->post(route('documents.store'), ['name' => 'Original', 'type' => 'legal', 'valid_until' => '2030-01-01', 'file' => fakePdf('original.pdf')]);
    $document = Document::query()->firstOrFail();
    $oldPath = $document->path;

    $this->actingAs($this->admin)->put(route('documents.update', $document), [
        'name' => 'Mudou', 'type' => 'other', 'valid_until' => '',
        'file' => UploadedFile::fake()->createWithContent('falso.pdf', 'texto'),
    ])->assertSessionHasErrors('file');

    $fresh = $document->fresh();
    expect($fresh->name)->toBe('Original')
        ->and($fresh->path)->toBe($oldPath)
        ->and($fresh->valid_until->toDateString())->toBe('2030-01-01')
        ->and(Storage::disk('local')->allFiles())->toBe([$oldPath]);
});

it('downloads names with percent, accents, quotes and non-latin characters without a 500', function (string $original) {
    $this->actingAs($this->admin)->post(route('documents.store'), ['name' => 'Doc', 'type' => 'other', 'file' => fakePdf($original)])
        ->assertSessionHasNoErrors();
    $document = Document::query()->firstOrFail();

    $response = $this->actingAs($this->admin)->get(route('documents.download', $document))->assertOk();

    expect($response->headers->get('Content-Disposition'))->toStartWith('attachment;')
        ->and($response->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff');
})->with([
    'percent' => ['Balanço 100% auditado.pdf'],
    'quotes' => ['certidão "negativa".pdf'],
    'cjk' => ['証明書.pdf'],
    'emoji' => ['ok ✅.pdf'],
]);

it('answers 404 (not 500) when the file is missing from the disk', function () {
    $document = Document::factory()->create(['company_id' => $this->company->id]);
    Storage::disk('local')->delete($document->path);

    $this->actingAs($this->admin)->get(route('documents.download', $document))->assertNotFound();
});

// --- Validade no fuso da empresa ---

it('agrees between status(), list filters, banner and menu counter around local midnight', function (string $timezone, string $localMoment) {
    m1qaSetCompany($this->company, ['timezone' => $timezone, 'document_alert_days' => 10]);
    $this->travelTo(Carbon::parse($localMoment, $timezone));
    $today = Carbon::now($timezone)->startOfDay();

    // Validades de hoje − 2 até hoje + 12 (dias locais).
    foreach (range(-2, 12) as $offset) {
        Document::factory()->create([
            'company_id' => $this->company->id,
            'name' => sprintf('Doc %+03d', $offset),
            'valid_until' => $today->copy()->addDays($offset)->toDateString(),
        ]);
    }
    Document::factory()->indefinite()->create(['company_id' => $this->company->id, 'name' => 'Doc sem validade']);

    $company = $this->company->fresh();
    $this->actingAs($this->admin);

    $byStatus = Document::query()->get()->groupBy(fn (Document $d) => $d->status($company)->value)->map->count();
    expect($byStatus->get('expired'))->toBe(2, $timezone)
        ->and($byStatus->get('expiring'))->toBe(11, $timezone) // hoje .. hoje + 10
        ->and($byStatus->get('valid'))->toBe(3, $timezone); // +11, +12, indeterminada

    foreach (DocumentStatus::cases() as $status) {
        $csv = $this->get(route('documents.export', ['status' => $status->value]))->streamedContent();
        expect(substr_count($csv, "\n") - 1)->toBe($byStatus->get($status->value), "{$timezone} export {$status->value}");
    }

    $this->get(route('documents.index'))->assertSee('2 documentos vencidos e 11 vencendo.')
        ->assertSee('Vence hoje')->assertSee('Vence em 1 dia')->assertSee('Vence em 10 dias');
    $this->get(route('dashboard'))->assertSee('<span class="nav-badge">13</span>', false);

    // Rótulo "Doc +00" = vence hoje (no fuso da empresa).
    $docToday = Document::query()->where('name', 'Doc +00')->firstOrFail();
    expect($docToday->statusLabel($company))->toBe('Vence hoje')
        ->and(Document::query()->where('name', 'Doc -01')->firstOrFail()->statusLabel($company))->toBe('Vencido');
})->with([
    'São Paulo 23:59' => ['America/Sao_Paulo', '2026-11-28 23:59:30'],
    'São Paulo 00:00' => ['America/Sao_Paulo', '2026-11-29 00:00:10'],
    'Tóquio 00:30 (UTC ainda é ontem)' => ['Asia/Tokyo', '2026-11-29 00:30'],
    'Kiritimati UTC+14 23:50' => ['Pacific/Kiritimati', '2026-11-28 23:50'],
    'Noronha 00:05' => ['America/Noronha', '2026-11-29 00:05'],
    'Rio Branco 23:55' => ['America/Rio_Branco', '2026-11-28 23:55'],
]);

it('moves a document from "Vence hoje" to "Vencido" exactly at local midnight, not at UTC midnight', function () {
    m1qaSetCompany($this->company, ['timezone' => 'America/Sao_Paulo']);
    $document = Document::factory()->create(['company_id' => $this->company->id, 'valid_until' => '2026-11-28']);
    $company = $this->company->fresh();

    $this->travelTo(Carbon::parse('2026-11-29 00:30', 'UTC')); // 21:30 em SP, dia 28
    expect($document->statusLabel($company))->toBe('Vence hoje');

    $this->travelTo(Carbon::parse('2026-11-29 02:59:59', 'UTC')); // 23:59:59 em SP
    expect($document->status($company))->toBe(DocumentStatus::Expiring);

    $this->travelTo(Carbon::parse('2026-11-29 03:00:00', 'UTC')); // 00:00 em SP, dia 29
    expect($document->status($company))->toBe(DocumentStatus::Expired);

    $this->actingAs($this->admin);
    expect(Document::query()->expired($company)->count())->toBe(1);
});

it('falls back to the default timezone and alert days for invalid settings', function () {
    m1qaSetCompany($this->company, ['timezone' => 'Mars/Olympus', 'document_alert_days' => '15']);
    $company = $this->company->fresh();

    expect($company->timezone())->toBe('America/Sao_Paulo')
        ->and($company->documentAlertDays())->toBe(30);
});

it('keeps date filters right when valid_until is stored as a plain Y-m-d (as MySQL DATE would return it)', function () {
    m1qaSetCompany($this->company, ['timezone' => 'America/Sao_Paulo']);
    $this->travelTo(Carbon::parse('2026-11-28 12:00', 'America/Sao_Paulo'));
    $doc = Document::factory()->create(['company_id' => $this->company->id]);
    DB::table('documents')->where('id', $doc->id)->update(['valid_until' => '2026-11-28']);
    $company = $this->company->fresh();
    $this->actingAs($this->admin);

    expect(Document::query()->expiring($company)->count())->toBe(1)
        ->and(Document::query()->expired($company)->count())->toBe(0)
        ->and($doc->fresh()->status($company))->toBe(DocumentStatus::Expiring);
});

it('does not count specific (tender) documents in the menu counter', function () {
    // M2: documents.tender_id tem FK — usa um edital real (agendado, sem contador de pendentes).
    $doc = Document::factory()->expired()->create(['company_id' => $this->company->id]);
    DB::table('documents')->where('id', $doc->id)->update(['tender_id' => tenderFor($this->company, 1)->id]);

    $this->actingAs($this->admin)->get(route('dashboard'))->assertDontSee('nav-badge', false);
    $this->actingAs($this->admin)->get(route('documents.edit', $doc->uuid))->assertNotFound();
});
