<?php

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Document;
use App\Models\Product;
use App\Models\PublicBody;
use App\Models\Segment;
use App\Models\Supplier;
use App\Models\SupplierContact;
use Illuminate\Support\Facades\Storage;

/*
| M1 — auditoria das escritas (plano 3.5 e 5.7, OWASP A09).
*/

beforeEach(function () {
    Storage::fake('local');
    $this->company = Company::factory()->create();
    $this->admin = companyAdminFor($this->company);
});

it('audits create, update and delete of a public body with changes', function () {
    $this->actingAs($this->admin)->post(route('public-bodies.store'), ['name' => 'Órgão', 'buying_unit' => 'Compras', 'uasg' => '111111']);
    $body = PublicBody::query()->firstOrFail();
    $this->actingAs($this->admin)->put(route('public-bodies.update', $body), ['name' => 'Órgão novo', 'buying_unit' => 'Compras', 'uasg' => '111111']);
    $this->actingAs($this->admin)->delete(route('public-bodies.destroy', $body));

    $logs = AuditLog::query()->where('subject_type', PublicBody::class)->orderBy('id')->get();

    expect($logs->pluck('action')->all())->toBe(['public_bodies.created', 'public_bodies.updated', 'public_bodies.deleted'])
        ->and($logs->pluck('company_id')->unique()->all())->toBe([$this->company->id])
        ->and($logs->pluck('user_id')->unique()->all())->toBe([$this->admin->id])
        ->and($logs[0]->meta['attributes']['uasg'])->toBe('111111')
        ->and($logs[1]->meta['changes'])->toBe(['name' => ['Órgão', 'Órgão novo']]);
});

it('records only the names of phone and e-mail fields for contacts (LGPD)', function () {
    $this->actingAs($this->admin)->post(route('suppliers.store'), [
        'name' => 'Brilho', 'legal_name' => 'Brilho Ltda', 'cnpj' => '11222333000181', 'contacts_sync' => 1,
        'contacts' => [['name' => 'Carla', 'phone' => '(51) 3221-4410', 'email' => 'carla@segredo.com']],
    ])->assertSessionHasNoErrors();

    $supplier = Supplier::query()->firstOrFail();
    $contact = SupplierContact::query()->firstOrFail();

    $this->actingAs($this->admin)->put(route('suppliers.update', $supplier), [
        'name' => 'Brilho', 'legal_name' => 'Brilho Ltda', 'cnpj' => '11222333000181', 'contacts_sync' => 1,
        'contacts' => [['uuid' => $contact->uuid, 'name' => 'Carla', 'phone' => '(51) 0000-0000', 'email' => 'outra@segredo.com']],
    ])->assertSessionHasNoErrors();

    $metas = AuditLog::query()->where('action', 'like', 'supplier_contacts.%')->get();
    expect($metas->pluck('action')->all())->toContain('supplier_contacts.created', 'supplier_contacts.updated');

    $json = json_encode(AuditLog::query()->pluck('meta')->all());
    expect($json)->not->toContain('segredo')->not->toContain('3221')->not->toContain('0000-0000');

    $update = $metas->firstWhere('action', 'supplier_contacts.updated');
    expect($update->meta['changes'])->toBe(['phone' => 'changed', 'email' => 'changed']);
});

it('audits each contact removed together with a deleted supplier (S-04)', function () {
    $supplier = Supplier::factory()->create(['company_id' => $this->company->id]);
    $primary = SupplierContact::factory()->primary()->create(['supplier_id' => $supplier->id, 'name' => 'Carla']);
    $other = SupplierContact::factory()->create(['supplier_id' => $supplier->id, 'name' => 'Davi']);

    $this->actingAs($this->admin)->delete(route('suppliers.destroy', $supplier))->assertRedirect(route('suppliers.index'));

    $deleted = AuditLog::query()->where('action', 'supplier_contacts.deleted')->get();
    expect(SupplierContact::withoutGlobalScopes()->count())->toBe(0)
        ->and($deleted->pluck('meta.name')->sort()->values()->all())->toBe(['Carla', 'Davi'])
        ->and($deleted->pluck('subject_id')->sort()->values()->all())->toBe(collect([$primary->id, $other->id])->sort()->values()->all())
        ->and(AuditLog::query()->where('action', 'suppliers.deleted')->count())->toBe(1);
});

it('audits link syncs with attached and detached UUIDs', function () {
    $segment = Segment::factory()->create(['company_id' => $this->company->id]);
    $product = Product::factory()->inSegment($segment)->create();
    $s1 = Supplier::factory()->create(['company_id' => $this->company->id]);
    $s2 = Supplier::factory()->create(['company_id' => $this->company->id]);
    $product->suppliers()->attach($s1);

    $this->actingAs($this->admin)->put(route('products.update', $product), [
        'name' => $product->name, 'type' => 'product', 'segment' => $segment->uuid, 'suppliers_sync' => 1, 'supplier_uuids' => [$s2->uuid],
    ])->assertSessionHasNoErrors();

    $log = AuditLog::query()->where('action', 'products.suppliers_synced')->firstOrFail();
    expect($log->meta)->toBe(['attached' => [$s2->uuid], 'detached' => [$s1->uuid]]);
});

it('summarizes long texts and never stores file contents or paths', function () {
    $segment = Segment::factory()->create(['company_id' => $this->company->id]);
    $product = Product::factory()->inSegment($segment)->create(['description' => 'Antes']);

    $this->actingAs($this->admin)->put(route('products.update', $product), [
        'name' => $product->name, 'type' => 'product', 'segment' => $segment->uuid, 'description' => 'Texto novo e longo',
    ]);
    $this->actingAs($this->admin)->post(route('documents.store'), ['name' => 'Doc', 'type' => 'other', 'file' => fakePdf('a.pdf')]);
    $document = Document::query()->firstOrFail();
    $this->actingAs($this->admin)->put(route('documents.update', $document), ['name' => 'Doc', 'type' => 'other', 'file' => fakePdf('b.pdf')]);

    expect(AuditLog::query()->where('action', 'products.updated')->firstOrFail()->meta['changes']['description'])->toBe('changed');

    $json = json_encode(AuditLog::query()->pluck('meta')->all());
    expect($json)->not->toContain('%PDF')->not->toContain('companies/')->not->toContain('Texto novo');

    expect(AuditLog::query()->where('action', 'documents.created')->exists())->toBeTrue()
        ->and(AuditLog::query()->where('action', 'documents.file_replaced')->exists())->toBeTrue();
});
