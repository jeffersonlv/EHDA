<?php

use App\Enums\Module;
use App\Enums\PermissionAction;
use App\Enums\PermissionEffect;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Document;
use App\Models\Product;
use App\Models\Segment;
use App\Models\Supplier;
use App\Models\SupplierContact;
use App\Services\Permissions\PermissionManager;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

/*
| Provas de conceito da revisão de segurança do M1 (docs/modulos/M01-seguranca.md).
| Cada teste descreve o comportamento SEGURO esperado. Os que falham por causa de
| um achado estão marcados com ->skip('SEC1-NN'): removam o skip junto com a correção.
| Os demais (sem skip) confirmam itens verificados como OK.
*/

beforeEach(function () {
    Storage::fake('local');
    $this->companyB = Company::factory()->create();
    $this->b = cadastrosFor($this->companyB, 'Bravo');
    $this->company = Company::factory()->create();
    $this->a = cadastrosFor($this->company, 'Alfa');
    $this->admin = companyAdminFor($this->company);
});

// ---------------------------------------------------------------- SEC1-01

it('SEC1-01: does not show supplier names in the product list or CSV to a user denied View on suppliers', function () {
    $user = memberFor($this->company, 'manager');
    app(PermissionManager::class)->setOverride($user, Module::Suppliers, PermissionAction::View, PermissionEffect::Deny);

    $this->actingAs($user)->get(route('suppliers.index'))->assertForbidden();

    $this->actingAs($user)->get(route('products.index'))->assertOk()->assertDontSee('Fornecedor Alfa');

    $csv = $this->actingAs($user)->get(route('products.export'))->streamedContent();
    expect($csv)->not->toContain('Fornecedor Alfa');
})->skip('SEC1-01');

it('SEC1-01: does not export product names in the supplier CSV to a user denied View on products', function () {
    $user = memberFor($this->company, 'manager');
    app(PermissionManager::class)->setOverride($user, Module::Products, PermissionAction::View, PermissionEffect::Deny);

    $this->actingAs($user)->get(route('products.index'))->assertForbidden();
    // A tela do fornecedor já esconde os produtos (comportamento correto, sem skip abaixo).
    $this->actingAs($user)->get(route('suppliers.show', $this->a['supplier']))->assertOk()->assertDontSee('Produto Alfa');

    $csv = $this->actingAs($user)->get(route('suppliers.export'))->streamedContent();
    expect($csv)->not->toContain('Produto Alfa');
})->skip('SEC1-01');

it('SEC1-01 (OK): hides products on the supplier screen without View on products', function () {
    $user = memberFor($this->company, 'manager');
    app(PermissionManager::class)->setOverride($user, Module::Products, PermissionAction::View, PermissionEffect::Deny);

    $this->actingAs($user)->get(route('suppliers.show', $this->a['supplier']))->assertOk()->assertDontSee('Produto Alfa');
});

// ---------------------------------------------------------------- SEC1-02

it('SEC1-02: rate-limits document uploads and replacements', function () {
    foreach (['documents.store', 'documents.update'] as $name) {
        $middleware = Route::getRoutes()->getByName($name)->gatherMiddleware();

        expect(collect($middleware)->contains(fn ($m) => is_string($m) && str_starts_with($m, 'throttle')))->toBeTrue($name);
    }
})->skip('SEC1-02');

// ---------------------------------------------------------------- OK: autorização

it('OK: Deny View closes export, download and edit even when the other actions are allowed', function () {
    // Admin do sistema ignora ajustes; usa Gerente com tudo liberado e Ver negado.
    $user = memberFor($this->company, 'manager');
    $manager = app(PermissionManager::class);
    foreach ([Module::Documents, Module::Suppliers] as $module) {
        $manager->setOverride($user, $module, PermissionAction::Export, PermissionEffect::Allow);
        $manager->setOverride($user, $module, PermissionAction::Update, PermissionEffect::Allow);
        $manager->setOverride($user, $module, PermissionAction::View, PermissionEffect::Deny);
    }

    $this->actingAs($user)->get(route('documents.export'))->assertForbidden();
    $this->actingAs($user)->get(route('documents.download', $this->a['document']))->assertForbidden();
    $this->actingAs($user)->get(route('suppliers.export'))->assertForbidden();
    $this->actingAs($user)->put(route('suppliers.update', $this->a['supplier']), [
        'name' => 'X', 'legal_name' => 'Y', 'cnpj' => $this->a['supplier']->cnpj,
    ])->assertForbidden();
});

it('OK: answers 404 (not 403) to company A for every B record, even without permissions', function () {
    $nobody = userWithPermissions($this->company, []);

    $this->actingAs($nobody)->get(route('documents.download', $this->b['document']))->assertNotFound();
    $this->actingAs($nobody)->get(route('suppliers.show', $this->b['supplier']))->assertNotFound();
    $this->actingAs($nobody)->delete(route('segments.destroy', $this->b['segment']))->assertNotFound();
});

// ---------------------------------------------------------------- OK: mass assignment e FKs

it('OK: refuses extra keys in contact rows (is_primary, company_id, supplier_id)', function () {
    $this->actingAs($this->admin)->put(route('suppliers.update', $this->a['supplier']), [
        'name' => 'Fornecedor Alfa', 'legal_name' => 'Razão Alfa Ltda', 'cnpj' => $this->a['supplier']->cnpj,
        'contacts' => [[
            'name' => 'Novo', 'email' => 'n@x.com',
            'supplier_id' => $this->b['supplier']->id, 'company_id' => $this->companyB->id, 'is_primary' => 1,
        ]],
    ])->assertSessionHasErrors('contacts.0');

    expect(SupplierContact::withoutGlobalScopes()->where('supplier_id', $this->b['supplier']->id)->count())->toBe(1);
});

it('OK: refuses a contact UUID of another supplier of the same company (no contact hijack)', function () {
    $other = Supplier::factory()->create(['company_id' => $this->company->id, 'name' => 'Outro']);
    $victim = SupplierContact::factory()->primary()->create(['supplier_id' => $other->id, 'name' => 'Vítima']);

    $this->actingAs($this->admin)->put(route('suppliers.update', $this->a['supplier']), [
        'name' => 'Fornecedor Alfa', 'legal_name' => 'Razão Alfa Ltda', 'cnpj' => $this->a['supplier']->cnpj,
        'contacts' => [['uuid' => $victim->uuid, 'name' => 'Sequestrado', 'email' => 'x@y.com']],
    ])->assertSessionHasErrors('contacts.0.uuid');

    expect($victim->fresh()->supplier_id)->toBe($other->id)->and($victim->fresh()->name)->toBe('Vítima');
});

it('OK: ignores company_id, segment_id and active sent on create', function () {
    $this->actingAs($this->admin)->post(route('products.store'), [
        'name' => 'Injetado', 'type' => 'product', 'segment' => $this->a['segment']->uuid,
        'segment_id' => $this->b['segment']->id, 'company_id' => $this->companyB->id,
    ])->assertSessionHasNoErrors();

    $product = Product::withoutGlobalScopes()->where('name', 'Injetado')->firstOrFail();
    expect($product->company_id)->toBe($this->company->id)->and($product->segment_id)->toBe($this->a['segment']->id);

    $this->actingAs($this->admin)->post(route('suppliers.store'), [
        'name' => 'Inativo?', 'legal_name' => 'X Ltda', 'cnpj' => '11222333000181', 'active' => 0,
    ])->assertSessionHasNoErrors();
    expect(Supplier::query()->where('name', 'Inativo?')->firstOrFail()->active)->toBeTrue();
});

it('OK: never links products and suppliers of different companies, by any path', function () {
    $this->actingAs($this->admin)->post(route('products.store'), [
        'name' => 'Cruzado', 'type' => 'product', 'segment' => $this->a['segment']->uuid,
        'suppliers_sync' => 1, 'supplier_uuids' => [$this->a['supplier']->uuid, $this->b['supplier']->uuid],
    ])->assertSessionHasErrors('supplier_uuids.1');

    $cross = DB::table('product_supplier')
        ->join('products', 'products.id', '=', 'product_supplier.product_id')
        ->join('suppliers', 'suppliers.id', '=', 'product_supplier.supplier_id')
        ->whereColumn('products.company_id', '!=', 'suppliers.company_id')
        ->count();
    expect($cross)->toBe(0)->and(Product::query()->where('name', 'Cruzado')->exists())->toBeFalse();
});

// ---------------------------------------------------------------- OK: busca, XSS, CSV

it('OK: treats % and _ in the search as literals and keeps the company scope', function () {
    $this->actingAs($this->admin)->get(route('suppliers.index', ['q' => '%']))->assertOk()->assertDontSee('Fornecedor Alfa');
    $this->actingAs($this->admin)->get(route('documents.index', ['q' => '_']))->assertOk()->assertDontSee('Documento Alfa');
    $this->actingAs($this->admin)->get(route('products.index', ['q' => "' OR 1=1 --"]))->assertOk()->assertDontSee('Produto Alfa')->assertDontSee('Produto Bravo');
    $this->actingAs($this->admin)->get(route('suppliers.index', ['q' => 'Bravo']))->assertOk()->assertDontSee('Fornecedor Bravo');
});

it('OK: escapes stored HTML in lists, forms and the delete confirmation', function () {
    $payload = '<img src=x onerror=alert(1)>';
    Product::withoutGlobalScopes()->whereKey($this->a['product']->id)->update(['name' => $payload, 'specification' => $payload]);
    Supplier::withoutGlobalScopes()->whereKey($this->a['supplier']->id)->update(['legal_name' => $payload]);
    Document::withoutGlobalScopes()->whereKey($this->a['document']->id)->update(['name' => $payload, 'original_name' => $payload.'.pdf']);

    foreach ([
        route('products.index'), route('products.edit', $this->a['product']),
        route('suppliers.index'), route('suppliers.show', $this->a['supplier']),
        route('documents.index'), route('documents.edit', $this->a['document']),
    ] as $url) {
        $html = $this->actingAs($this->admin)->get($url)->assertOk()->getContent();
        expect($html)->not->toContain($payload)->and($html)->toContain(e($payload));
    }
});

it('OK: neutralizes formulas in user text exported to CSV (legal name, specification, file name)', function () {
    Supplier::withoutGlobalScopes()->whereKey($this->a['supplier']->id)->update(['legal_name' => '=cmd|"/c calc"!A1']);
    Product::withoutGlobalScopes()->whereKey($this->a['product']->id)->update(['specification' => '@SUM(1+1)']);
    Document::withoutGlobalScopes()->whereKey($this->a['document']->id)->update(['original_name' => '+evil.pdf']);

    $suppliers = $this->actingAs($this->admin)->get(route('suppliers.export'))->streamedContent();
    $products = $this->actingAs($this->admin)->get(route('products.export'))->streamedContent();
    $documents = $this->actingAs($this->admin)->get(route('documents.export'))->streamedContent();

    expect($suppliers)->toContain("\"'=cmd|\"\"/c calc\"\"!A1\"")
        ->and($products)->toContain("'@SUM(1+1)")
        ->and($documents)->toContain("'+evil.pdf");
});

// ---------------------------------------------------------------- OK: upload e download

it('OK: downloads only as attachment with pdf type, no-store and nosniff, never inline', function () {
    $this->actingAs($this->admin)->post(route('documents.store'), [
        'name' => 'Poliglota', 'type' => 'other',
        'file' => UploadedFile::fake()->createWithContent("x\";\r\nSet-Cookie: a=b.pdf", "%PDF-1.4\n<html><script>alert(1)</script></html>\n%%EOF\n"),
    ])->assertSessionHasNoErrors();

    $document = Document::query()->where('name', 'Poliglota')->firstOrFail();
    $response = $this->actingAs($this->admin)->get(route('documents.download', $document))->assertOk();

    $disposition = (string) $response->headers->get('Content-Disposition');
    expect($disposition)->toStartWith('attachment;')
        ->and($disposition)->not->toContain("\r")->not->toContain("\n")
        ->and($response->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->headers->has('Set-Cookie') ? implode(',', $response->headers->all('set-cookie')) : '')->not->toContain('a=b');
});

it('OK: keeps company B files intact and unreachable when A guesses the UUID', function () {
    $path = $this->b['document']->path;

    $this->actingAs($this->admin)->get(route('documents.download', $this->b['document']))->assertNotFound();
    $this->actingAs($this->admin)->put(route('documents.update', $this->b['document']), [
        'name' => 'x', 'type' => 'other', 'file' => fakePdf(),
    ])->assertNotFound();
    $this->actingAs($this->admin)->delete(route('documents.destroy', $this->b['document']))->assertNotFound();

    expect(Storage::disk('local')->exists($path))->toBeTrue()
        ->and(Document::withoutGlobalScopes()->find($this->b['document']->id)->path)->toBe($path);
});

// ---------------------------------------------------------------- OK: auditoria

it('OK: never writes contact phone, mobile or e-mail to the audit log, in any event', function () {
    $this->actingAs($this->admin)->put(route('suppliers.update', $this->a['supplier']), [
        'name' => 'Fornecedor Alfa', 'legal_name' => 'Razão Alfa Ltda', 'cnpj' => $this->a['supplier']->cnpj,
        'contacts_sync' => 1, 'primary_contact' => 0,
        'contacts' => [['name' => 'Joana', 'phone' => '(11) 3333-4444', 'mobile' => '(11) 98888-7777', 'email' => 'joana@pessoal.com']],
    ])->assertSessionHasNoErrors();
    expect(SupplierContact::query()->where('name', 'Joana')->exists())->toBeTrue();

    $this->actingAs($this->admin)->delete(route('suppliers.destroy', $this->a['supplier']))->assertRedirect();
    $this->actingAs($this->admin)->get(route('suppliers.export'))->streamedContent();

    $all = AuditLog::query()->get()->map(fn (AuditLog $log) => json_encode($log->meta))->implode("\n");
    expect($all)->not->toContain('3333-4444')->not->toContain('98888')->not->toContain('joana@pessoal.com');
});
