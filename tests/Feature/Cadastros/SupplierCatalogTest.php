<?php

use App\Models\Company;
use App\Models\Supplier;
use App\Models\SupplierCatalogItem;
use App\Services\Documents\DocumentStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->company = Company::factory()->create(['settings' => ['timezone' => 'America/Sao_Paulo']]);
    $this->admin = companyAdminFor($this->company);
    $this->supplier = Supplier::factory()->create(['company_id' => $this->company->id]);
});

function catalogTextFile(string $name = 'tabela.txt'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, "Preço unitário: 10,00\n");
}

it('adds a link item with optional name and description and lists it with the date', function () {
    $this->travelTo(Carbon::parse('2026-12-10 10:00', 'America/Sao_Paulo'));
    $this->actingAs($this->admin)->post(route('suppliers.catalog.store', $this->supplier), [
        'catalog_kind' => 'link', 'catalog_url' => 'https://exemplo.com.br/catalogo', 'catalog_name' => 'Catálogo 2026', 'catalog_description' => 'Linha completa',
        'catalog_link_consent' => '1',
    ])->assertRedirect(route('suppliers.show', $this->supplier).'#catalogo');

    $item = SupplierCatalogItem::query()->firstOrFail();
    expect($item->kind)->toBe('link')->and($item->path)->toBeNull()->and($item->name)->toBe('Catálogo 2026')
        ->and($item->responsibility_accepted_at)->not->toBeNull();

    $this->travelTo(Carbon::parse('2026-12-14 10:00', 'America/Sao_Paulo'));
    $this->actingAs($this->admin)->get(route('suppliers.show', $this->supplier))
        ->assertSee('Catálogo 2026')->assertSee('inserido em 10/12/2026 — há 4 dias')->assertSee('rel="noopener noreferrer nofollow"', false);
});

it('stores an uploaded file under a random name in the company private folder and serves it to the company only', function () {
    $this->actingAs($this->admin)->post(route('suppliers.catalog.store', $this->supplier), [
        'catalog_kind' => 'file', 'catalog_file_consent' => '1', 'catalog_file' => catalogTextFile('../../segredo.txt'),
    ])->assertRedirect();

    $item = SupplierCatalogItem::query()->firstOrFail();
    expect($item->kind)->toBe('file')
        ->and($item->path)->toStartWith("companies/{$this->company->uuid}/supplier-catalog/")
        ->and($item->path)->toMatch('/\/[0-9a-f-]{36}\.txt$/')
        ->and($item->path)->not->toContain('segredo')
        ->and($item->original_name)->toBe('segredo.txt');
    Storage::disk('local')->assertExists($item->path);

    $this->actingAs($this->admin)->get(route('suppliers.catalog.download', [$this->supplier, $item]))
        ->assertOk()->assertHeader('Content-Disposition')
        ->assertHeader('Cache-Control', 'no-store, private');
});

it('rejects a file whose content does not match its extension', function () {
    $fake = UploadedFile::fake()->createWithContent('planilha.pdf', "isto não é um pdf\n");

    $this->actingAs($this->admin)->post(route('suppliers.catalog.store', $this->supplier), ['catalog_kind' => 'file', 'catalog_file_consent' => '1', 'catalog_file' => $fake])
        ->assertSessionHasErrors('catalog_file');

    expect(SupplierCatalogItem::query()->count())->toBe(0);
    Storage::disk('local')->assertDirectoryEmpty("companies/{$this->company->uuid}/supplier-catalog");
});

it('rejects a disallowed extension even when the content is harmless', function () {
    $fake = UploadedFile::fake()->createWithContent('script.php', '<?php echo 1;');

    $this->actingAs($this->admin)->post(route('suppliers.catalog.store', $this->supplier), ['catalog_kind' => 'file', 'catalog_file_consent' => '1', 'catalog_file' => $fake])
        ->assertSessionHasErrors('catalog_file');
    expect(SupplierCatalogItem::query()->count())->toBe(0);
});

it('requires the responsibility consent for any link', function () {
    $this->actingAs($this->admin)->post(route('suppliers.catalog.store', $this->supplier), ['catalog_kind' => 'link', 'catalog_url' => 'https://exemplo.com.br'])
        ->assertSessionHasErrors(['catalog_link_consent']);
    expect(SupplierCatalogItem::query()->count())->toBe(0);
});

it('requires a second, explicit consent for http links', function () {
    $this->actingAs($this->admin)->post(route('suppliers.catalog.store', $this->supplier), [
        'catalog_kind' => 'link', 'catalog_url' => 'http://exemplo.com.br/tabela', 'catalog_link_consent' => '1',
    ])->assertSessionHasErrors(['catalog_http_consent']);
    expect(SupplierCatalogItem::query()->count())->toBe(0);

    $this->actingAs($this->admin)->post(route('suppliers.catalog.store', $this->supplier), [
        'catalog_kind' => 'link', 'catalog_url' => 'http://exemplo.com.br/tabela', 'catalog_link_consent' => '1', 'catalog_http_consent' => '1',
    ])->assertSessionHasNoErrors();
    expect(SupplierCatalogItem::query()->where('url', 'http://exemplo.com.br/tabela')->exists())->toBeTrue();
});

it('rejects links that are not http or https', function (string $url) {
    $this->actingAs($this->admin)->post(route('suppliers.catalog.store', $this->supplier), ['catalog_kind' => 'link', 'catalog_url' => $url, 'catalog_link_consent' => '1', 'catalog_http_consent' => '1'])
        ->assertSessionHasErrors('catalog_url');
    expect(SupplierCatalogItem::query()->count())->toBe(0);
})->with(['javascript:alert(1)', 'data:text/html,<script>alert(1)</script>', 'ftp://exemplo.com/a.pdf', 'exemplo sem esquema']);

it('needs a choice of file or link, and only validates the chosen one', function () {
    $this->actingAs($this->admin)->post(route('suppliers.catalog.store', $this->supplier), [])
        ->assertSessionHasErrors(['catalog_kind']);

    $this->actingAs($this->admin)->post(route('suppliers.catalog.store', $this->supplier), ['catalog_kind' => 'file'])
        ->assertSessionHasErrors(['catalog_file']);

    $this->actingAs($this->admin)->post(route('suppliers.catalog.store', $this->supplier), ['catalog_kind' => 'link'])
        ->assertSessionHasErrors(['catalog_url']);

    // Escolheu arquivo: o link preenchido por engano é ignorado, não gravado.
    $this->actingAs($this->admin)->post(route('suppliers.catalog.store', $this->supplier), [
        'catalog_kind' => 'file', 'catalog_file_consent' => '1', 'catalog_file' => catalogTextFile(), 'catalog_url' => 'https://exemplo.com.br',
    ])->assertSessionHasNoErrors();

    $item = SupplierCatalogItem::query()->firstOrFail();
    expect($item->kind)->toBe('file')->and($item->url)->toBeNull();
    expect(SupplierCatalogItem::query()->count())->toBe(1);
});

it('removes a file item and its file after the commit', function () {
    $this->actingAs($this->admin)->post(route('suppliers.catalog.store', $this->supplier), ['catalog_kind' => 'file', 'catalog_file_consent' => '1', 'catalog_file' => catalogTextFile()]);
    $item = SupplierCatalogItem::query()->firstOrFail();
    $path = $item->path;

    $this->actingAs($this->admin)->delete(route('suppliers.catalog.destroy', [$this->supplier, $item]))
        ->assertRedirect(route('suppliers.show', $this->supplier).'#catalogo');

    expect(SupplierCatalogItem::query()->count())->toBe(0);
    Storage::disk('local')->assertMissing($path);
});

it('counts catalog files against the company storage quota', function () {
    $this->actingAs($this->admin)->post(route('suppliers.catalog.store', $this->supplier), ['catalog_kind' => 'file', 'catalog_file_consent' => '1', 'catalog_file' => catalogTextFile()]);

    expect(app(DocumentStorage::class)->usedBytes($this->company))->toBeGreaterThan(0);
});

it('isolates catalogs between companies: another company gets 404 and cannot download or delete', function () {
    $otherAdmin = companyAdminFor(Company::factory()->create());
    $this->actingAs($this->admin)->post(route('suppliers.catalog.store', $this->supplier), ['catalog_kind' => 'file', 'catalog_file_consent' => '1', 'catalog_file' => catalogTextFile()]);
    $item = SupplierCatalogItem::query()->firstOrFail();

    $this->actingAs($otherAdmin)->get(route('suppliers.show', $this->supplier))->assertNotFound();
    $this->actingAs($otherAdmin)->get(route('suppliers.catalog.download', [$this->supplier, $item]))->assertNotFound();
    $this->actingAs($otherAdmin)->delete(route('suppliers.catalog.destroy', [$this->supplier, $item]))->assertNotFound();

    expect(SupplierCatalogItem::withoutGlobalScopes()->count())->toBe(1);
    Storage::disk('local')->assertExists($item->path);
});

it('refuses an item of another supplier in the same company', function () {
    $this->actingAs($this->admin)->post(route('suppliers.catalog.store', $this->supplier), ['catalog_kind' => 'file', 'catalog_file_consent' => '1', 'catalog_file' => catalogTextFile()]);
    $item = SupplierCatalogItem::query()->firstOrFail();
    $otherSupplier = Supplier::factory()->create(['company_id' => $this->company->id]);

    $this->actingAs($this->admin)->get(route('suppliers.catalog.download', [$otherSupplier, $item]))->assertNotFound();
    $this->actingAs($this->admin)->delete(route('suppliers.catalog.destroy', [$otherSupplier, $item]))->assertNotFound();
    expect(SupplierCatalogItem::query()->count())->toBe(1);
});

it('lets a member of the company download the catalog file', function () {
    $this->actingAs($this->admin)->post(route('suppliers.catalog.store', $this->supplier), ['catalog_kind' => 'file', 'catalog_file_consent' => '1', 'catalog_file' => catalogTextFile()]);
    $item = SupplierCatalogItem::query()->firstOrFail();
    $viewer = memberFor($this->company, 'operator');
    $this->actingAs($viewer)->get(route('suppliers.catalog.download', [$this->supplier, $item]))->assertSuccessful();

    expect($viewer->can('update', $this->supplier))->toBeTrue(); // perfil operador pode editar fornecedores
});

it('opens a previewable file inline with a sandbox header for non-PDF content', function () {
    $this->actingAs($this->admin)->post(route('suppliers.catalog.store', $this->supplier), ['catalog_kind' => 'file', 'catalog_file_consent' => '1', 'catalog_file' => catalogTextFile()]);
    $item = SupplierCatalogItem::query()->firstOrFail();

    $this->actingAs($this->admin)->get(route('suppliers.catalog.view', [$this->supplier, $item]))
        ->assertOk()
        ->assertHeader('Content-Disposition')
        ->assertHeader('Content-Security-Policy', 'sandbox')
        ->assertHeader('X-Content-Type-Options', 'nosniff');
});

it('does not preview a PDF in the sandbox, but still serves it inline', function () {
    $this->actingAs($this->admin)->post(route('suppliers.catalog.store', $this->supplier), [
        'catalog_kind' => 'file', 'catalog_file_consent' => '1', 'catalog_file' => UploadedFile::fake()->createWithContent('folder.pdf', '%PDF-1.4 conteúdo'),
    ]);
    $item = SupplierCatalogItem::query()->firstOrFail();

    $response = $this->actingAs($this->admin)->get(route('suppliers.catalog.view', [$this->supplier, $item]))->assertOk();
    expect($response->headers->get('Content-Disposition'))->toStartWith('inline')
        ->and($response->headers->get('Content-Security-Policy'))->not->toContain('sandbox');
});

it('refuses to open an Office file inline (download only)', function () {
    $zip = tempnam(sys_get_temp_dir(), 'docx');
    $archive = new ZipArchive;
    $archive->open($zip, ZipArchive::OVERWRITE);
    $archive->addFromString('word/document.xml', '<w:document/>');
    $archive->close();

    $this->actingAs($this->admin)->post(route('suppliers.catalog.store', $this->supplier), [
        'catalog_kind' => 'file', 'catalog_file_consent' => '1', 'catalog_file' => UploadedFile::fake()->createWithContent('proposta.docx', file_get_contents($zip)),
    ])->assertSessionHasNoErrors();
    unlink($zip);
    $item = SupplierCatalogItem::query()->firstOrFail();

    $this->actingAs($this->admin)->get(route('suppliers.catalog.view', [$this->supplier, $item]))->assertNotFound();
    $this->actingAs($this->admin)->get(route('suppliers.catalog.download', [$this->supplier, $item]))
        ->assertOk()->assertHeader('Content-Disposition');
});

it('does not open another company item inline', function () {
    $otherAdmin = companyAdminFor(Company::factory()->create());
    $this->actingAs($this->admin)->post(route('suppliers.catalog.store', $this->supplier), ['catalog_kind' => 'file', 'catalog_file_consent' => '1', 'catalog_file' => catalogTextFile()]);
    $item = SupplierCatalogItem::query()->firstOrFail();

    $this->actingAs($otherAdmin)->get(route('suppliers.catalog.view', [$this->supplier, $item]))->assertNotFound();
});

it('shows the catalog clip in the supplier list only for suppliers with catalog items', function () {
    $this->actingAs($this->admin)->post(route('suppliers.catalog.store', $this->supplier), ['catalog_kind' => 'file', 'catalog_file_consent' => '1', 'catalog_file' => catalogTextFile()]);
    $withLinkOnly = Supplier::factory()->create(['company_id' => $this->company->id, 'name' => 'Só Link']);
    catalogLinkFor($this->company, $withLinkOnly);
    $empty = Supplier::factory()->create(['company_id' => $this->company->id, 'name' => 'Sem Catálogo']);

    $this->actingAs($this->admin)->get(route('suppliers.index'))
        ->assertOk()
        ->assertSee('1 item no catálogo')
        ->assertDontSee('2 itens no catálogo');

    $html = $this->actingAs($this->admin)->get(route('suppliers.index'))->getContent();
    expect(substr_count($html, 'title="1 item no catálogo"'))->toBe(2); // clipe só em quem tem item
});

it('renders the file-or-link choice as an Alpine component with both panels', function () {
    $html = $this->actingAs($this->admin)->get(route('suppliers.show', $this->supplier))->getContent();

    expect($html)->toContain('x-data="catalogKind"')
        ->toContain('name="catalog_kind" value="file"')
        ->toContain('name="catalog_kind" value="link"')
        ->toContain('x-show="isFile"')
        ->toContain('x-show="isLink"');
});

it('requires the responsibility consent for a file too', function () {
    $this->actingAs($this->admin)->post(route('suppliers.catalog.store', $this->supplier), [
        'catalog_kind' => 'file', 'catalog_file' => catalogTextFile(),
    ])->assertSessionHasErrors(['catalog_file_consent']);

    expect(SupplierCatalogItem::query()->count())->toBe(0);
});
