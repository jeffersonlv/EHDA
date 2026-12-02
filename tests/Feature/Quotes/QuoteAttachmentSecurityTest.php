<?php

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Document;
use App\Models\Quote;
use App\Services\Documents\DocumentStorage;
use Database\Seeders\DemoPdf;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

/*
| M3 — PDF da devolutiva (plano 5.4): upload seguro, troca, remoção, cota única, download e limitadores.
*/

beforeEach(function () {
    Storage::fake('local');
    $this->company = Company::factory()->create();
    $this->w = cadastrosFor($this->company, 'Alfa');
    $this->quote = Quote::factory()->forSupplier($this->w['supplier'], $this->w['contact'])->state(['product_id' => $this->w['product']->id])->create();
    $this->admin = companyAdminFor($this->company);
    $this->body = fn (array $extra = []) => array_merge(answerPayload($this->company, ['answered_at' => $this->quote->requested_at->toDateString()]), $extra);
});

function sizedPdf(int $bytes, string $name = 'proposta.pdf'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, str_pad(DemoPdf::make('Proposta'), $bytes, ' '));
}

function quoteFiles(Company $company): array
{
    return Storage::disk('local')->allFiles($company->storagePath().'/quotes');
}

it('stores a valid PDF under the company quotes folder with a UUID name and a sanitized original name', function () {
    $this->actingAs($this->admin)->put(route('quotes.answer', $this->quote), ($this->body)(['file' => fakePdf('../../Proposta Final.pdf')]))->assertRedirect();

    $q = Quote::withoutGlobalScopes()->find($this->quote->id);
    expect($q->datasheet_path)->toMatch('#^companies/'.$this->company->uuid.'/quotes/[0-9a-f-]{36}\.pdf$#')
        ->and($q->datasheet_original_name)->toBe('Proposta Final.pdf')->and($q->datasheet_size)->toBeGreaterThan(100);
    Storage::disk('local')->assertExists($q->datasheet_path);

    $log = AuditLog::where('action', 'quotes.attachment_uploaded')->firstOrFail();
    expect(json_encode($log->meta))->not->toContain('companies/')->and($log->meta['size'])->toBe($q->datasheet_size);
});

it('refuses malicious or invalid uploads without touching disk or database, keeping the typed data', function (callable $file, ?string $message) {
    $response = $this->actingAs($this->admin)->from(route('quotes.show', $this->quote))->put(route('quotes.answer', $this->quote), ($this->body)(['file' => $file(), 'price' => '11,80']));

    $response->assertRedirect(route('quotes.show', $this->quote))->assertSessionHasErrors('file')->assertSessionHasInput('price', '11,80');
    if ($message) {
        expect(session('errors')->first('file'))->toBe($message);
    }
    $q = Quote::withoutGlobalScopes()->find($this->quote->id);
    expect($q->status->value)->toBe('awaiting')->and($q->datasheet_path)->toBeNull()->and(quoteFiles($this->company))->toBe([]);
})->with([
    'php renamed to pdf' => [fn () => UploadedFile::fake()->createWithContent('x.pdf', '<?php echo 1;'), null],
    'fake mime png' => [fn () => UploadedFile::fake()->createWithContent('x.pdf', "\x89PNG\r\n\x1a\n".str_repeat('a', 50)), null],
    'double extension' => [fn () => UploadedFile::fake()->createWithContent('x.pdf.php', DemoPdf::make('x')), null],
    'empty file' => [fn () => UploadedFile::fake()->createWithContent('x.pdf', ''), null],
    'hostile name with png' => [fn () => UploadedFile::fake()->createWithContent("a\0b.png", DemoPdf::make('x')), null],
    'one byte over 10 MB' => [fn () => sizedPdf(10 * 1024 * 1024 + 1), null],
    '14 MB with the size in the message' => [fn () => sizedPdf(14 * 1024 * 1024 + 300 * 1024), 'O arquivo tem 14,3 MB e o limite é 10 MB.'],
]);

it('accepts a PDF of exactly 10 MB', function () {
    $this->actingAs($this->admin)->put(route('quotes.answer', $this->quote), ($this->body)(['file' => sizedPdf(10 * 1024 * 1024)]))->assertSessionDoesntHaveErrors()->assertRedirect(route('quotes.show', $this->quote));
    expect(quoteFiles($this->company))->toHaveCount(1);
});

it('replaces the PDF deleting the old one only after the commit', function () {
    $this->actingAs($this->admin)->put(route('quotes.answer', $this->quote), ($this->body)(['file' => fakePdf('a.pdf', 'A')]));
    $old = Quote::withoutGlobalScopes()->find($this->quote->id)->datasheet_path;

    $this->actingAs($this->admin)->put(route('quotes.answer', $this->quote), ($this->body)(['file' => fakePdf('b.pdf', 'B')]))->assertRedirect();
    $new = Quote::withoutGlobalScopes()->find($this->quote->id)->datasheet_path;

    expect($new)->not->toBe($old);
    Storage::disk('local')->assertMissing($old);
    Storage::disk('local')->assertExists($new);
    expect(AuditLog::where('action', 'quotes.attachment_replaced')->count())->toBe(1);
});

it('deletes the new file and keeps the old one when the transaction fails', function () {
    $this->actingAs($this->admin)->put(route('quotes.answer', $this->quote), ($this->body)(['file' => fakePdf('a.pdf', 'A')]));
    $old = Quote::withoutGlobalScopes()->find($this->quote->id)->datasheet_path;

    DB::listen(function ($query) {
        if (str_starts_with($query->sql, 'update "quotes"')) {
            throw new RuntimeException('boom');
        }
    });

    expect(fn () => $this->actingAs($this->admin)->withoutExceptionHandling()->put(route('quotes.answer', $this->quote), ($this->body)(['file' => fakePdf('b.pdf', 'B'), 'price' => '12,00'])))
        ->toThrow(RuntimeException::class);

    expect(quoteFiles($this->company))->toBe([$old])->and(Quote::withoutGlobalScopes()->find($this->quote->id)->datasheet_path)->toBe($old);
});

it('removes the PDF on request, and refuses removing and sending at the same time', function () {
    $this->actingAs($this->admin)->put(route('quotes.answer', $this->quote), ($this->body)(['file' => fakePdf('a.pdf', 'A')]));
    $path = Quote::withoutGlobalScopes()->find($this->quote->id)->datasheet_path;

    $this->actingAs($this->admin)->put(route('quotes.answer', $this->quote), ($this->body)(['remove_attachment' => '1', 'file' => fakePdf('c.pdf', 'C')]))->assertSessionHasErrors('remove_attachment');
    Storage::disk('local')->assertExists($path);

    $this->actingAs($this->admin)->put(route('quotes.answer', $this->quote), ($this->body)(['remove_attachment' => '1']))->assertRedirect();
    $q = Quote::withoutGlobalScopes()->find($this->quote->id);
    expect($q->datasheet_path)->toBeNull()->and($q->datasheet_original_name)->toBeNull()->and($q->datasheet_size)->toBeNull();
    Storage::disk('local')->assertMissing($path);
    expect(AuditLog::where('action', 'quotes.attachment_removed')->count())->toBe(1);
});

it('counts quote PDFs and documents in one quota per company', function () {
    config(['ehda.documents.company_quota_mb' => 1]);
    Document::factory()->create(['company_id' => $this->company->id, 'size' => 700 * 1024]);
    $other = Company::factory()->create();
    Document::factory()->create(['company_id' => $other->id, 'size' => 5 * 1024 * 1024]); // a B lotada não afeta a A

    // 700 KB de documentos + 400 KB do PDF > 1 MB.
    $this->actingAs($this->admin)->put(route('quotes.answer', $this->quote), ($this->body)(['file' => sizedPdf(400 * 1024)]))->assertSessionHasErrors('file');
    expect(session('errors')->first('file'))->toContain('limite de 1 MB')->and(quoteFiles($this->company))->toBe([])
        ->and(Quote::withoutGlobalScopes()->find($this->quote->id)->status->value)->toBe('awaiting');

    // 200 KB cabem; a partir daí o espaço do orçamento reduz o que sobra aos documentos.
    $this->actingAs($this->admin)->put(route('quotes.answer', $this->quote), ($this->body)(['file' => sizedPdf(200 * 1024)]))->assertSessionDoesntHaveErrors();
    expect(app(DocumentStorage::class)->usedBytes($this->company))->toBeGreaterThan(900 * 1024);
    $this->actingAs(companyAdminFor($this->company))->post(route('documents.store'), ['name' => 'Novo', 'type' => 'other', 'file' => sizedPdf(200 * 1024)])->assertSessionHasErrors('file');
});

it('lets a replacement fit by releasing the size of the old PDF', function () {
    config(['ehda.documents.company_quota_mb' => 1]);
    Document::factory()->create(['company_id' => $this->company->id, 'size' => 300 * 1024]);
    $this->actingAs($this->admin)->put(route('quotes.answer', $this->quote), ($this->body)(['file' => sizedPdf(600 * 1024)]))->assertSessionDoesntHaveErrors();

    // 300 + 600 = 900 KB; trocar por 700 KB dá 1.000 KB, abaixo do teto, só porque os 600 KB antigos saem.
    $this->actingAs($this->admin)->put(route('quotes.answer', $this->quote), ($this->body)(['file' => sizedPdf(700 * 1024)]))->assertSessionDoesntHaveErrors();
    $this->actingAs($this->admin)->put(route('quotes.answer', $this->quote), ($this->body)(['file' => sizedPdf(800 * 1024)]))->assertSessionHasErrors('file');
});

it('downloads as attachment, never inline, with private cache headers and an audit row', function () {
    $this->actingAs($this->admin)->put(route('quotes.answer', $this->quote), ($this->body)(['file' => fakePdf('Proposta Limpamais.pdf')]));

    $response = $this->actingAs($this->admin)->get(route('quotes.attachment', $this->quote))->assertOk();
    expect($response->headers->get('Content-Type'))->toContain('application/pdf')
        ->and($response->headers->get('Content-Disposition'))->toStartWith('attachment')->and($response->headers->get('Content-Disposition'))->toContain('Proposta Limpamais.pdf')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')->toContain('private');
    expect(AuditLog::where('action', 'quotes.attachment_downloaded')->count())->toBe(1);

    Storage::disk('local')->delete(Quote::withoutGlobalScopes()->find($this->quote->id)->datasheet_path);
    $this->actingAs($this->admin)->get(route('quotes.attachment', $this->quote))->assertNotFound();

    $none = Quote::factory()->forSupplier($this->w['supplier'], $this->w['contact'])->state(['product_id' => $this->w['product']->id])->create();
    $this->actingAs($this->admin)->get(route('quotes.attachment', $none))->assertNotFound();
});

it('uses the named limiters with separate counters: uploads shared with documents, downloads and exports apart', function () {
    $named = fn (string $route) => collect(Route::getRoutes()->getByName($route)->gatherMiddleware())->first(fn ($m) => is_string($m) && str_starts_with($m, 'throttle:'));
    expect($named('quotes.answer'))->toBe('throttle:document-uploads')->and($named('documents.store'))->toBe('throttle:document-uploads')
        ->and($named('quotes.attachment'))->toBe('throttle:downloads')->and($named('quotes.export'))->toBe('throttle:exports')->and($named('quotes.compare.export'))->toBe('throttle:exports');

    config(['ehda.rate_limits.uploads_per_minute' => 2, 'ehda.rate_limits.downloads_per_minute' => 60, 'ehda.rate_limits.exports_per_minute' => 10]);
    $this->actingAs($this->admin);

    $this->post(route('documents.store'), ['name' => 'D', 'type' => 'other', 'file' => fakePdf('d.pdf')])->assertRedirect();
    $this->put(route('quotes.answer', $this->quote), ($this->body)(['file' => fakePdf('a.pdf')]))->assertRedirect();
    $this->put(route('quotes.answer', $this->quote), ($this->body)())->assertStatus(429);

    // Os uploads esgotados não bloqueiam download nem exportação (contadores separados).
    for ($i = 0; $i < 5; $i++) {
        $this->get(route('quotes.attachment', $this->quote))->assertOk();
    }
    $this->get(route('quotes.export'))->assertOk();
});
