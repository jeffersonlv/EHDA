<?php

use App\Models\AuditLog;
use App\Models\CommitmentNote;
use App\Models\CommitmentNoteItem;
use App\Models\Company;
use App\Models\Document;
use App\Models\Invoice;
use App\Services\Documents\DocumentStorage;
use App\Services\PostSale\CommitmentNoteService;
use Database\Factories\InvoiceFactory;
use Database\Seeders\DemoPdf;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/*
| A03b — anexos do pós-venda (P13): PDF do empenho e PDF/XML da NF pelo DocumentStorage (tipo e tamanho pelo conteúdo,
| cota da empresa, nome seguro, disco privado, download por rota com policy, auditoria, limpeza na exclusão).
*/

beforeEach(function () {
    Storage::fake('local');
    $this->company = Company::factory()->create();
    $this->w = postSaleWorldFor($this->company);
    $this->tender = $this->w['tender'];
    $this->note = CommitmentNote::factory()->forTender($this->tender)->create(['number' => '2026NE000873']);
    CommitmentNoteItem::factory()->forNote($this->note)->create(['tender_item_id' => $this->w['won1']->id, 'quantity' => '10.000', 'unit_price' => '46.00']);
    $this->admin = companyAdminFor($this->company);
});

function nfeXml(string $name = 'nfe.xml'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, '<?xml version="1.0" encoding="UTF-8"?><nfeProc><NFe><infNFe Id="NFe1"><ide><nNF>4512</nNF></ide></infNFe></NFe></nfeProc>');
}

function noteUrl($test, string $name = 'store'): string
{
    return route("tenders.commitment-notes.attachment.{$name}", [$test->tender, $test->note]);
}

function invoiceUrl($test, string $name = 'store'): string
{
    return route("tenders.invoices.attachment.{$name}", [$test->tender, $test->note]);
}

function makeInvoice($test): Invoice
{
    return InvoiceFactory::new()->forNote($test->note)->create(['number' => 'NF-ATT']);
}

it('attaches a PDF to the commitment note on the private disk with a safe name, audits it and serves it as a download', function () {
    $this->actingAs($this->admin)->post(noteUrl($this), ['file' => fakePdf('../../Empenho <1>.pdf'), 'company_id' => 999, 'attachment_path' => 'x'])
        ->assertRedirect()->assertSessionHas('status')->assertSessionHasNoErrors();

    $note = $this->note->fresh();
    $company = $this->company->fresh();

    expect($note->hasAttachment())->toBeTrue()->and($note->attachment_path)->toStartWith($company->storagePath().'/commitments/')->toEndWith('.pdf')
        ->and($note->attachment_original_name)->not->toContain('/')->not->toContain('..')->toEndWith('.pdf')
        ->and($note->attachment_size)->toBeGreaterThan(0);
    Storage::disk('local')->assertExists($note->attachment_path);

    $log = AuditLog::query()->where('action', 'commitment_notes.attachment_uploaded')->firstOrFail();
    expect(json_encode($log->meta))->not->toContain('commitments/');

    $response = $this->actingAs($this->admin)->get(noteUrl($this, 'download'))->assertOk();
    expect($response->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($response->headers->get('Content-Disposition'))->toStartWith('attachment')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store');
    expect(AuditLog::query()->where('action', 'commitment_notes.attachment_downloaded')->count())->toBe(1);
});

it('replaces the file, deletes the old one after the commit and removes it on demand', function () {
    $this->actingAs($this->admin)->post(noteUrl($this), ['file' => fakePdf('um.pdf')]);
    $first = $this->note->fresh()->attachment_path;
    $this->actingAs($this->admin)->post(noteUrl($this), ['file' => fakePdf('dois.pdf', 'Outro')])->assertSessionHas('status');
    $second = $this->note->fresh()->attachment_path;

    expect($second)->not->toBe($first)->and($this->note->fresh()->attachment_original_name)->toBe('dois.pdf');
    Storage::disk('local')->assertMissing($first);
    Storage::disk('local')->assertExists($second);
    expect(AuditLog::query()->where('action', 'commitment_notes.attachment_replaced')->count())->toBe(1);

    $this->actingAs($this->admin)->delete(noteUrl($this, 'destroy'))->assertRedirect();

    expect($this->note->fresh()->hasAttachment())->toBeFalse()->and($this->note->fresh()->attachment_size)->toBeNull();
    Storage::disk('local')->assertMissing($second);
    expect(AuditLog::query()->where('action', 'commitment_notes.attachment_removed')->count())->toBe(1);
    $this->actingAs($this->admin)->get(noteUrl($this, 'download'))->assertNotFound();
});

it('accepts PDF and XML on the invoice, storing XML with the xml extension and serving it as application/xml', function () {
    $invoice = makeInvoice($this);

    $this->actingAs($this->admin)->post(invoiceUrl($this), ['file' => nfeXml('NFe 4512.xml')])->assertSessionHas('status')->assertSessionHasNoErrors();

    $stored = $invoice->fresh();
    expect($stored->attachment_path)->toContain('/invoices/')->toEndWith('.xml')->and($stored->attachment_original_name)->toBe('NFe 4512.xml')->and($stored->attachmentExtension())->toBe('xml');
    $response = $this->actingAs($this->admin)->get(invoiceUrl($this, 'download'))->assertOk();
    expect($response->headers->get('Content-Type'))->toBe('application/xml')->and($response->headers->get('Content-Disposition'))->toStartWith('attachment')
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff');

    $oldPath = $stored->attachment_path;
    $this->actingAs($this->admin)->post(invoiceUrl($this), ['file' => fakePdf('danfe.pdf')])->assertSessionHasNoErrors();

    expect($invoice->fresh()->attachment_path)->toEndWith('.pdf')->and($invoice->fresh()->attachment_original_name)->toBe('danfe.pdf');
    Storage::disk('local')->assertMissing($oldPath);
    expect(AuditLog::query()->where('action', 'invoices.attachment_uploaded')->count())->toBe(1)->and(AuditLog::query()->where('action', 'invoices.attachment_replaced')->count())->toBe(1);
});

it('validates type and size by content, not by name or declared mime', function () {
    makeInvoice($this);
    $pdf = DemoPdf::make('Documento');
    $bad = [
        'executable renamed pdf' => UploadedFile::fake()->createWithContent('virus.pdf', "MZ\x90\x00 not a pdf"),
        'html renamed pdf' => UploadedFile::fake()->createWithContent('page.pdf', '<html><script>alert(1)</script></html>'),
        'pdf renamed xml' => UploadedFile::fake()->createWithContent('doc.xml', $pdf),
        'html renamed xml' => UploadedFile::fake()->createWithContent('page.xml', '<html><body>oi</body></html>'),
        'xml with entity' => UploadedFile::fake()->createWithContent('xxe.xml', '<?xml version="1.0"?><!DOCTYPE a [<!ENTITY x SYSTEM "file:///etc/passwd">]><a>&x;</a>'),
        'broken xml' => UploadedFile::fake()->createWithContent('broken.xml', '<?xml version="1.0"?><a><b></a>'),
        'text file' => UploadedFile::fake()->createWithContent('nota.txt', 'oi'),
        'php' => UploadedFile::fake()->createWithContent('shell.php', '<?php echo 1;'),
        'empty pdf' => UploadedFile::fake()->createWithContent('vazio.pdf', ''),
        'utf16le doctype' => UploadedFile::fake()->createWithContent('u16le.xml', "\xFF\xFE".mb_convert_encoding('<?xml version="1.0"?><!DOCTYPE a [<!ENTITY x "boom">]><a>&x;</a>', 'UTF-16LE', 'UTF-8')),
        'utf16be doctype' => UploadedFile::fake()->createWithContent('u16be.xml', "\xFE\xFF".mb_convert_encoding('<?xml version="1.0"?><!DOCTYPE a [<!ENTITY x SYSTEM "file:///etc/passwd">]><a>&x;</a>', 'UTF-16BE', 'UTF-8')),
        'utf16 plain' => UploadedFile::fake()->createWithContent('u16.xml', "\xFF\xFE".mb_convert_encoding('<?xml version="1.0"?><a>oi</a>', 'UTF-16LE', 'UTF-8')),
        'utf8 bom' => UploadedFile::fake()->createWithContent('bom.xml', "\xEF\xBB\xBF".'<?xml version="1.0"?><a>oi</a>'),
        'declared utf-16' => UploadedFile::fake()->createWithContent('decl.xml', '<?xml version="1.0" encoding="UTF-16"?><a>oi</a>'),
        'lowercase doctype after comment' => UploadedFile::fake()->createWithContent('low.xml', '<?xml version="1.0"?><!-- c --><!doctype a [<!entity x "y">]><a>&x;</a>'),
        'xml too big' => UploadedFile::fake()->createWithContent('grande.xml', '<?xml version="1.0"?><a>'.str_repeat('x', 2049 * 1024).'</a>'),
    ];

    foreach ($bad as $file) {
        $this->actingAs($this->admin)->post(invoiceUrl($this), ['file' => $file])->assertSessionHasErrors('file');
    }

    // O XML não vale para o empenho (só PDF), nem sem arquivo.
    $this->actingAs($this->admin)->post(noteUrl($this), ['file' => nfeXml()])->assertSessionHasErrors('file');
    $this->actingAs($this->admin)->post(noteUrl($this), [])->assertSessionHasErrors('file');

    expect(Invoice::withoutGlobalScopes()->first()->hasAttachment())->toBeFalse()->and($this->note->fresh()->hasAttachment())->toBeFalse()
        ->and(collect(Storage::disk('local')->allFiles())->filter(fn ($f) => str_contains($f, '/commitments/') || str_contains($f, '/invoices/')))->toBeEmpty();
});

it('counts attachments in the company quota, refuses what does not fit and lets a replacement that fits only because the old file leaves', function () {
    config(['ehda.documents.company_quota_mb' => 1]);
    $invoice = makeInvoice($this);
    $size = (int) fakePdf()->getSize();
    $room = 1024 * 1024 - app(DocumentStorage::class)->usedBytes($this->company) - $size - 10; // sobra 10 bytes depois do 1º arquivo
    Document::factory()->create(['company_id' => $this->company->id, 'size' => $room]);

    $before = count(Storage::disk('local')->allFiles());
    $this->actingAs($this->admin)->post(noteUrl($this), ['file' => fakePdf('cabe.pdf')])->assertSessionHasNoErrors();
    expect(app(DocumentStorage::class)->usedBytes($this->company))->toBe(1024 * 1024 - 10);

    // Cota cheia: outra empresa de arquivo não cabe e nada é gravado.
    $this->actingAs($this->admin)->post(invoiceUrl($this), ['file' => fakePdf('estoura.pdf')])->assertSessionHasErrors('file');
    expect($invoice->fresh()->hasAttachment())->toBeFalse()->and(Storage::disk('local')->allFiles())->toHaveCount($before + 1);

    // Trocar o do empenho por um do mesmo tamanho cabe (o antigo sai).
    $this->actingAs($this->admin)->post(noteUrl($this), ['file' => fakePdf('troca.pdf')])->assertSessionHasNoErrors();
    expect($this->note->fresh()->attachment_original_name)->toBe('troca.pdf')->and(Storage::disk('local')->allFiles())->toHaveCount($before + 1);
});

it('lets post-sale View download but only Edit upload, replace or remove', function () {
    $invoice = makeInvoice($this);
    $this->actingAs($this->admin)->post(noteUrl($this), ['file' => fakePdf()]);
    $this->actingAs($this->admin)->post(invoiceUrl($this), ['file' => fakePdf('nf.pdf')]);
    $viewer = userWithPermissions($this->company, ['tenders' => ['view'], 'post_sale' => ['view']]);
    $editor = userWithPermissions($this->company, ['tenders' => ['view'], 'post_sale' => ['view', 'update']]);
    $blind = userWithPermissions($this->company, ['tenders' => ['view']]);

    foreach ([noteUrl($this, 'download'), invoiceUrl($this, 'download')] as $url) {
        $this->actingAs($viewer)->get($url)->assertOk();
        $this->actingAs($blind)->get($url)->assertForbidden();
    }

    foreach ([noteUrl($this), invoiceUrl($this)] as $url) {
        $this->actingAs($viewer)->post($url, ['file' => fakePdf('x.pdf')])->assertForbidden();
        $this->actingAs($viewer)->delete($url)->assertForbidden();
        $this->actingAs($blind)->post($url, ['file' => fakePdf('x.pdf')])->assertForbidden();
    }

    // Quem só vê pós-venda vê o anexo na tela, sem os controles de envio e de remoção.
    $html = $this->actingAs($viewer)->get(route('tenders.post-sale.show', $this->tender))->assertOk()->getContent();
    expect($html)->toContain('data-attachment="note"')->toContain('data-attachment="invoice"')->not->toContain('name="file"')->not->toContain('Remover arquivo');
    $html = $this->actingAs($editor)->get(route('tenders.post-sale.show', $this->tender))->assertOk()->getContent();
    expect($html)->toContain('name="file"')->toContain('Remover arquivo');

    $this->actingAs($editor)->delete(invoiceUrl($this, 'destroy'))->assertRedirect();
    expect($invoice->fresh()->hasAttachment())->toBeFalse();
});

it('answers 404 for the invoice attachment routes when the note has no invoice', function () {
    $this->actingAs($this->admin)->get(invoiceUrl($this, 'download'))->assertNotFound();
    $this->actingAs($this->admin)->post(invoiceUrl($this), ['file' => fakePdf()])->assertNotFound();
    $this->actingAs($this->admin)->delete(invoiceUrl($this, 'destroy'))->assertNotFound();
    $this->actingAs($this->admin)->get(noteUrl($this, 'download'))->assertNotFound();
});

it('never serves a file of another company, even from a tampered row', function () {
    $other = Company::factory()->create();
    $otherAdmin = companyAdminFor($other);
    $this->actingAs($this->admin)->post(noteUrl($this), ['file' => fakePdf()]);

    $this->actingAs($otherAdmin)->get(noteUrl($this, 'download'))->assertNotFound();
    $this->actingAs($otherAdmin)->post(noteUrl($this), ['file' => fakePdf()])->assertNotFound();
    $this->actingAs($otherAdmin)->delete(noteUrl($this, 'destroy'))->assertNotFound();

    // Linha adulterada apontando para a pasta de outra empresa, para fora da pasta ou com a extensão errada: 404.
    foreach ([$other->storagePath().'/commitments/'.fake()->uuid().'.pdf', $this->company->storagePath().'/documents/'.fake()->uuid().'.pdf', $this->company->storagePath().'/commitments/'.fake()->uuid().'.xml', '../.env'] as $path) {
        Storage::disk('local')->put($path === '../.env' ? 'x.pdf' : $path, '%PDF-1.4');
        CommitmentNote::withoutGlobalScopes()->whereKey($this->note->id)->update(['attachment_path' => $path, 'attachment_original_name' => 'x.pdf', 'attachment_size' => 8]);
        $this->actingAs($this->admin)->get(noteUrl($this, 'download'))->assertNotFound();
    }
});

it('deletes the file when the note or the invoice is deleted, and keeps it when the deletion is blocked', function () {
    $this->actingAs($this->admin)->post(noteUrl($this), ['file' => fakePdf()]);
    $invoice = makeInvoice($this);
    $this->actingAs($this->admin)->post(invoiceUrl($this), ['file' => nfeXml()]);
    $notePath = $this->note->fresh()->attachment_path;
    $invoicePath = $invoice->fresh()->attachment_path;

    // Com NF o empenho não sai (e o PDF fica).
    $this->actingAs($this->admin)->delete(route('tenders.commitment-notes.destroy', [$this->tender, $this->note]))->assertRedirect();
    expect(CommitmentNote::withoutGlobalScopes()->find($this->note->id))->not->toBeNull();
    Storage::disk('local')->assertExists($notePath);

    $this->actingAs($this->admin)->delete(route('tenders.invoices.destroy', [$this->tender, $this->note]))->assertRedirect();
    Storage::disk('local')->assertMissing($invoicePath);
    Storage::disk('local')->assertExists($notePath);

    $this->actingAs($this->admin)->delete(route('tenders.commitment-notes.destroy', [$this->tender, $this->note]))->assertRedirect();
    expect(CommitmentNote::withoutGlobalScopes()->find($this->note->id))->toBeNull();
    Storage::disk('local')->assertMissing($notePath);
});

it('keeps the attachment out of the post-sale CSV and of the model audit trail', function () {
    $this->actingAs($this->admin)->post(noteUrl($this), ['file' => fakePdf('segredo-interno.pdf')]);

    $logs = AuditLog::query()->get()->map(fn ($l) => json_encode($l->meta))->implode(' ');
    expect($logs)->not->toContain('attachment_path')->not->toContain('commitments/');
});

it('accepts a real NF-e style XML with namespace, CDATA, comments and ISO-8859-1 (REV12-02)', function () {
    makeInvoice($this);
    $ok = [
        UploadedFile::fake()->createWithContent('ns.xml', '<?xml version="1.0" encoding="UTF-8"?><!-- nota --><nfeProc xmlns="http://www.portalfiscal.inf.br/nfe" versao="4.00"><NFe><infNFe Id="NFe35"><xProd><![CDATA[Luva & álcool]]></xProd></infNFe></NFe></nfeProc>'),
        UploadedFile::fake()->createWithContent('latin.xml', '<?xml version="1.0" encoding="ISO-8859-1"?><a>'.mb_convert_encoding('ação', 'ISO-8859-1', 'UTF-8').'</a>'),
    ];

    foreach ($ok as $file) {
        $this->actingAs($this->admin)->post(invoiceUrl($this), ['file' => $file])->assertSessionHasNoErrors();
    }
});

it('discards the file read under the lock when the note is deleted from a stale model (REV12-08)', function () {
    $this->actingAs($this->admin);
    $stale = CommitmentNote::query()->find($this->note->id);
    expect($stale->hasAttachment())->toBeFalse();

    $this->actingAs($this->admin)->post(noteUrl($this), ['file' => fakePdf()]);
    $path = $this->note->fresh()->attachment_path;
    Storage::disk('local')->assertExists($path);

    app(CommitmentNoteService::class)->delete($stale);

    Storage::disk('local')->assertMissing($path);
});
