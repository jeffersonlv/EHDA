<?php

use App\Models\Company;
use App\Models\Document;
use App\Rules\PdfFile;
use App\Services\Documents\DocumentStorage;
use Database\Seeders\DemoPdf;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

/*
| M1 — segurança do upload de PDF (plano 5.5). Tudo recusado → 422, nada no disco nem no banco.
*/

beforeEach(function () {
    Storage::fake('local');
    $this->company = Company::factory()->create();
    $this->admin = companyAdminFor($this->company);
});

function assertNothingStored(): void
{
    expect(Document::withoutGlobalScopes()->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBe([]);
}

it('refuses fake PDFs', function (UploadedFile $file) {
    // No Windows, finfo não abre o arquivo temporário do upload (teste só roda no CI Linux).
    if (PHP_OS_FAMILY === 'Windows' && $file->getClientOriginalName() === 'shell.pdf') {
        $this->markTestSkipped('finfo não abre o arquivo temporário do upload no Windows.');
    }

    $this->actingAs($this->admin)->postJson(route('documents.store'), ['name' => 'Ataque', 'type' => 'other', 'file' => $file])
        ->assertStatus(422)->assertJsonValidationErrors('file');

    assertNothingStored();
})->with([
    'php renamed to pdf' => fn () => realUpload('shell.pdf', '<?php system($_GET["c"]); ?>'),
    'html renamed to pdf' => fn () => UploadedFile::fake()->createWithContent('page.pdf', '<html><script>alert(1)</script></html>'),
    'pdf header with php extension' => fn () => UploadedFile::fake()->createWithContent('shell.php', DemoPdf::make('x')),
    'double extension pdf.php' => fn () => UploadedFile::fake()->createWithContent('doc.pdf.php', DemoPdf::make('x')),
    'text with pdf client mime' => fn () => UploadedFile::fake()->createWithContent('doc.pdf', 'apenas texto')->mimeType('application/pdf'),
    'empty file' => fn () => UploadedFile::fake()->createWithContent('vazio.pdf', ''),
    'too big (10 MB + 1 KB)' => fn () => UploadedFile::fake()->createWithContent('grande.pdf', DemoPdf::make('x').str_repeat(' ', 10 * 1024 * 1024 + 1024)),
]);

it('accepts a file of exactly 10 MB', function () {
    $pdf = DemoPdf::make('x');
    $file = UploadedFile::fake()->createWithContent('limite.pdf', $pdf.str_repeat(' ', 10 * 1024 * 1024 - strlen($pdf)));

    expect(Validator::make(['file' => $file], ['file' => [new PdfFile]])->passes())->toBeTrue();
});

it('sanitizes the original name and never uses it in the path', function (string $clientName, string $expected) {
    $this->actingAs($this->admin)->post(route('documents.store'), ['name' => 'Doc', 'type' => 'other', 'file' => fakePdf($clientName)])
        ->assertSessionHasNoErrors();

    $document = Document::query()->firstOrFail();
    expect($document->original_name)->toBe($expected)
        ->and($document->path)->toMatch('#^companies/'.$this->company->uuid.'/documents/[0-9a-f-]{36}\.pdf$#');
})->with([
    'traversal' => ['../../etc/passwd.pdf', 'passwd.pdf'],
    'backslash' => ['..\\..\\windows\\boot.pdf', 'boot.pdf'],
    'control chars' => ["nota\x00\x07fiscal.pdf", 'notafiscal.pdf'],
]);

it('caps very long names at 190 characters keeping the .pdf', function () {
    $name = DocumentStorage::sanitizeName(str_repeat('a', 300).'.pdf');

    expect(mb_strlen($name))->toBe(190)->and($name)->toEndWith('.pdf');
    expect(DocumentStorage::sanitizeName('semextensao'))->toBe('semextensao.pdf')
        ->and(DocumentStorage::sanitizeName('/'))->toBe('documento.pdf');
});

it('ignores path, tender_id, company_id, size and original_name sent in the body', function () {
    $other = Company::factory()->create();
    $admin = companyAdminFor($this->company);

    $this->actingAs($admin)->post(route('documents.store'), [
        'name' => 'Doc', 'type' => 'other', 'file' => fakePdf('ok.pdf'),
        'path' => '../../.env', 'tender_id' => 5, 'company_id' => $other->id, 'size' => 1, 'original_name' => 'x.exe',
    ])->assertSessionHasNoErrors();

    $document = Document::query()->firstOrFail();
    expect($document->tender_id)->toBeNull()
        ->and($document->company_id)->toBe($this->company->id)
        ->and($document->size)->toBeGreaterThan(1)
        ->and($document->original_name)->toBe('ok.pdf')
        ->and($document->path)->not->toContain('..');
});
