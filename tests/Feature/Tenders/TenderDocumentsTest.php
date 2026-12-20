<?php

use App\Enums\TenderStatus;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Document;
use App\Models\Tender;
use Database\Seeders\DemoPdf;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/*
| M2 — aba Documentos do edital (ADR-0006, plano 5.6) e aba Esclarecimentos.
*/

beforeEach(function () {
    Storage::fake('local');
    $this->company = Company::factory()->create();
    $this->tender = tenderFor($this->company, 1, ['session_at' => now()->addDays(10)->startOfHour()]);
    $this->admin = companyAdminFor($this->company);
});

it('uploads a specific notice with the original name as default and downloads it', function () {
    $this->actingAs($this->admin)->post(route('tenders.documents.store', $this->tender), ['file' => fakePdf('edital_pe045-2026.pdf'), 'type' => 'notice'])
        ->assertSessionHasNoErrors()->assertRedirect(route('tenders.documents.index', $this->tender));

    $document = Document::query()->where('tender_id', $this->tender->id)->sole();
    expect($document->name)->toBe('edital_pe045-2026')
        ->and($document->type->value)->toBe('notice');

    $log = AuditLog::where('action', 'documents.created')->sole();
    expect($log->meta['tender'])->toBe($this->tender->uuid)->and($log->meta)->not->toHaveKey('path');

    $response = $this->actingAs($this->admin)->get(route('tenders.documents.download', [$this->tender, $document]))->assertOk();
    expect($response->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($response->headers->get('Content-Disposition'))->toContain('attachment')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store');

    $this->actingAs($this->admin)->get(route('tenders.documents.index', $this->tender))
        ->assertSee('Documentos específicos deste edital (1)')->assertSee('edital_pe045-2026.pdf')->assertSee('Edital');
});

it('deletes a specific document and its file after the commit', function () {
    $document = Document::factory()->create(['company_id' => $this->company->id, 'tender_id' => $this->tender->id]);

    $this->actingAs($this->admin)->delete(route('tenders.documents.destroy', [$this->tender, $document]))->assertRedirect();

    expect(Document::withoutGlobalScopes()->find($document->id))->toBeNull()
        ->and(AuditLog::where('action', 'documents.deleted')->sole()->meta['tender'])->toBe($this->tender->uuid);
    Storage::disk('local')->assertMissing($document->path);
});

it('attaches general documents without duplicates, hides them from the drawer and detaches', function () {
    [$one, $two, $three] = Document::factory()->count(3)->sequence(['name' => 'Doc Um'], ['name' => 'Doc Dois'], ['name' => 'Doc Três'])->create(['company_id' => $this->company->id]);

    $this->actingAs($this->admin)->post(route('tenders.documents.attach', $this->tender), ['document_uuids' => [$one->uuid, $two->uuid]])
        ->assertSessionHasNoErrors()->assertSessionHas('status', '2 documentos vinculados.');
    $this->actingAs($this->admin)->post(route('tenders.documents.attach', $this->tender), ['document_uuids' => [$one->uuid]])
        ->assertSessionHas('status', 'Nenhum documento novo vinculado.');

    expect(DB::table('document_tender')->where('tender_id', $this->tender->id)->count())->toBe(2)
        ->and(DB::table('document_tender')->where('tender_id', $this->tender->id)->pluck('company_id')->unique()->all())->toBe([$this->company->id])
        ->and(AuditLog::where('action', 'tenders.documents_attached')->sole()->meta['documents'])->toEqualCanonicalizing([$one->uuid, $two->uuid]);

    $html = $this->actingAs($this->admin)->get(route('tenders.documents.index', $this->tender))->assertOk()->getContent();
    expect($html)->toContain('Documentos gerais vinculados (2)')
        ->and($html)->toContain('value="'.$three->uuid.'"')
        ->and($html)->not->toContain('value="'.$one->uuid.'"');

    $this->actingAs($this->admin)->delete(route('tenders.documents.detach', [$this->tender, $one]))->assertRedirect();
    expect(DB::table('document_tender')->where('tender_id', $this->tender->id)->pluck('document_id')->all())->toBe([$two->id])
        ->and(Document::withoutGlobalScopes()->find($one->id))->not->toBeNull()
        ->and(AuditLog::where('action', 'tenders.documents_detached')->sole()->meta['documents'])->toBe([$one->uuid]);
});

it('shows the expiry alert and badge only while the tender is scheduled', function () {
    $expiring = Document::factory()->create(['company_id' => $this->company->id, 'name' => 'CND vencendo', 'valid_until' => now()->addDays(2)->toDateString()]);
    $this->tender->generalDocuments()->attach($expiring->id, ['company_id' => $this->company->id]);

    $this->actingAs($this->admin)->get(route('tenders.documents.index', $this->tender))
        ->assertSee('1 documento vence antes da sessão')->assertSee('antes da sessão');
    $this->actingAs($this->admin)->get(route('tenders.show', $this->tender))->assertSee('1 vence antes da sessão');

    Tender::withoutGlobalScopes()->whereKey($this->tender->id)->update(['status' => TenderStatus::Pending->value, 'status_pending' => true, 'session_at' => now()->subDay()]);
    $this->actingAs($this->admin)->get(route('tenders.documents.index', $this->tender))
        ->assertDontSee('vence antes da sessão')->assertDontSee('>antes da sessão<', false);
});

it('refuses malicious uploads with 422 and stores nothing', function (UploadedFile $file) {
    // No Windows, finfo não abre o arquivo temporário do upload (teste só roda no CI Linux).
    if (PHP_OS_FAMILY === 'Windows' && $file->getClientOriginalName() === 'shell.pdf') {
        $this->markTestSkipped('finfo não abre o arquivo temporário do upload no Windows.');
    }

    $this->actingAs($this->admin)->postJson(route('tenders.documents.store', $this->tender), ['type' => 'notice', 'file' => $file])
        ->assertStatus(422)->assertJsonValidationErrors('file');

    expect(Document::withoutGlobalScopes()->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBe([]);
})->with([
    'php renamed to pdf' => fn () => realUpload('shell.pdf', '<?php system($_GET["c"]); ?>'),
    'text with pdf client mime' => fn () => UploadedFile::fake()->createWithContent('doc.pdf', 'apenas texto')->mimeType('application/pdf'),
    'empty file' => fn () => UploadedFile::fake()->createWithContent('vazio.pdf', ''),
    'too big' => fn () => UploadedFile::fake()->createWithContent('grande.pdf', DemoPdf::make('x').str_repeat(' ', 10 * 1024 * 1024 + 1024)),
]);

it('shows the empty clarification state with a link to the form', function () {
    $this->actingAs($this->admin)->get(route('tenders.clarifications', $this->tender))->assertOk()
        ->assertSee('Nenhum esclarecimento registrado')
        ->assertSee(route('tenders.edit', $this->tender).'#clarification', false);
});

it('shows the clarification escaped with line breaks preserved', function () {
    Tender::withoutGlobalScopes()->whereKey($this->tender->id)->update(['clarification' => "Pergunta: <script>alert(1)</script>\nResposta: sim"]);

    $this->actingAs($this->admin)->get(route('tenders.clarifications', $this->tender))->assertOk()
        ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
        ->assertDontSee('<script>alert(1)</script>', false)
        ->assertSee('whitespace-pre-line', false)
        ->assertSee('Editar esclarecimento');
    $this->actingAs($this->admin)->get(route('tenders.show', $this->tender))->assertSee('Registrado');
});
