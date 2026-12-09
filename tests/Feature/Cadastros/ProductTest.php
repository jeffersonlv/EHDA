<?php

use App\Enums\ProductType;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Product;
use App\Models\Segment;
use App\Models\Supplier;
use Illuminate\Database\QueryException;

beforeEach(function () {
    $this->company = Company::factory()->create();
    $this->segment = Segment::factory()->create(['company_id' => $this->company->id, 'name' => 'Limpeza']);
    $this->other = Segment::factory()->create(['company_id' => $this->company->id, 'name' => 'EPI']);
    $this->supplier = Supplier::factory()->create(['company_id' => $this->company->id, 'name' => 'Brilho Sul']);
    $this->admin = companyAdminFor($this->company);
});

function productPayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Detergente neutro 5 L',
        'type' => 'product',
        'segment' => test()->segment->uuid,
        'unit' => 'Galão',
        'description' => 'Detergente líquido.',
        'specification' => 'pH neutro.',
    ], $overrides);
}

it('creates and updates a product with its suppliers', function () {
    $this->actingAs($this->admin)->post(route('products.store'), productPayload(['suppliers_sync' => 1, 'supplier_uuids' => [$this->supplier->uuid]]))
        ->assertRedirect(route('products.index', ['segment' => $this->segment->uuid]));

    $product = Product::query()->firstOrFail();
    expect($product->type)->toBe(ProductType::Product)
        ->and($product->segment_id)->toBe($this->segment->id)
        ->and($product->suppliers()->pluck('name')->all())->toBe(['Brilho Sul']);

    $this->actingAs($this->admin)->put(route('products.update', $product), productPayload([
        'name' => 'Limpeza de caixa d’água', 'type' => 'service', 'segment' => $this->other->uuid, 'suppliers_sync' => 1,
    ]))->assertRedirect();

    $product->refresh();
    expect($product->type)->toBe(ProductType::Service)
        ->and($product->segment_id)->toBe($this->other->id)
        ->and($product->suppliers()->count())->toBe(0);
});

it('keeps the supplier links when the form does not carry the picker', function () {
    $product = Product::factory()->inSegment($this->segment)->create();
    $product->suppliers()->attach($this->supplier);

    $this->actingAs($this->admin)->put(route('products.update', $product), productPayload(['name' => $product->name]))->assertSessionHasNoErrors();

    expect($product->suppliers()->count())->toBe(1);
});

it('validates name uniqueness, type, segment and text limits', function () {
    Product::factory()->inSegment($this->segment)->create(['name' => 'Repetido']);

    $this->actingAs($this->admin)->post(route('products.store'), productPayload(['name' => 'Repetido']))->assertSessionHasErrors('name');
    $this->actingAs($this->admin)->post(route('products.store'), productPayload(['type' => 'goods']))->assertSessionHasErrors('type');
    $this->actingAs($this->admin)->post(route('products.store'), productPayload(['segment' => '']))->assertSessionHasErrors('segment');
    $this->actingAs($this->admin)->post(route('products.store'), productPayload(['description' => str_repeat('a', 5001)]))->assertSessionHasErrors('description');
    $this->actingAs($this->admin)->post(route('products.store'), productPayload(['specification' => str_repeat('a', 20001)]))->assertSessionHasErrors('specification');
    $this->actingAs($this->admin)->post(route('products.store'), productPayload(['unit' => str_repeat('a', 31)]))->assertSessionHasErrors('unit');
});

it('filters by segment, type and search and shows counts per segment', function () {
    Product::factory()->inSegment($this->segment)->create(['name' => 'Detergente']);
    Product::factory()->inSegment($this->segment)->service()->create(['name' => 'Higienização']);
    Product::factory()->inSegment($this->other)->create(['name' => 'Luva nitrílica']);

    $this->actingAs($this->admin)->get(route('products.index', ['segment' => $this->segment->uuid]))
        ->assertSee('Detergente')->assertSee('Higienização')->assertDontSee('Luva nitrílica')->assertSee('2 itens em Limpeza');

    $this->actingAs($this->admin)->get(route('products.index', ['type' => 'service']))
        ->assertSee('Higienização')->assertDontSee('Luva nitrílica');

    $this->actingAs($this->admin)->get(route('products.index', ['q' => 'luva']))
        ->assertSee('Luva nitrílica')->assertDontSee('Higienização');

    $html = $this->actingAs($this->admin)->get(route('products.index'))->getContent();
    expect($html)->toMatch('/Todos os segmentos<\/span>\s*<span class="pill-count tabular-nums">3</')
        ->and($html)->toMatch('/Limpeza<\/span>\s*<span class="pill-count tabular-nums">2</');
});

it('shows two supplier names and +N', function () {
    $product = Product::factory()->inSegment($this->segment)->create();
    foreach (['Alfa', 'Beta', 'Gama', 'Delta'] as $name) {
        $product->suppliers()->attach(Supplier::factory()->create(['company_id' => $this->company->id, 'name' => $name]));
    }

    // Desktop: 2 nomes + "+2"; celular/tablet (card): todos os nomes visíveis (QA1-03).
    $this->actingAs($this->admin)->get(route('products.index'))
        ->assertSee('Alfa, Beta, <span class="badge badge-neutral" aria-hidden="true">+2</span>', false)
        ->assertSee('<span class="lg:hidden">Alfa, Beta, Delta, Gama</span>', false);
});

it('deletes a product, removing its links and keeping the suppliers', function () {
    $product = Product::factory()->inSegment($this->segment)->create();
    $product->suppliers()->attach($this->supplier);

    $this->actingAs($this->admin)->delete(route('products.destroy', $product))->assertRedirect(route('products.index'));

    // Soft delete: some na hora; apaga de vez depois do prazo do desfazer.
    expect(Product::query()->count())->toBe(0);
    $this->travel(61)->seconds();
    $this->artisan('ehda:purge-trash');

    expect(Product::withoutGlobalScopes()->withTrashed()->count())->toBe(0)
        ->and(Supplier::query()->count())->toBe(1)
        ->and(DB::table('product_supplier')->count())->toBe(0);
});

it('manages segments and blocks deleting a segment that has products', function () {
    $this->actingAs($this->admin)->post(route('segments.store'), ['name' => 'Papelaria'])->assertRedirect();
    $this->actingAs($this->admin)->post(route('segments.store'), ['name' => 'Papelaria'])->assertSessionHasErrors('name');

    $papelaria = Segment::query()->where('name', 'Papelaria')->firstOrFail();
    $this->actingAs($this->admin)->put(route('segments.update', $papelaria), ['name' => 'Papelaria e escritório'])->assertRedirect();
    expect($papelaria->fresh()->name)->toBe('Papelaria e escritório');

    Product::factory()->count(2)->inSegment($this->segment)->create();

    $this->actingAs($this->admin)->from(route('products.index'))->delete(route('segments.destroy', $this->segment))
        ->assertRedirect(route('products.index'))
        ->assertSessionHas('error', 'Este segmento tem 2 produtos. Mova ou exclua os 2 produtos antes.');

    expect(Segment::query()->whereKey($this->segment->id)->exists())->toBeTrue()
        ->and(AuditLog::query()->where('action', 'segments.delete_blocked')->exists())->toBeTrue();

    $this->actingAs($this->admin)->deleteJson(route('segments.destroy', $this->segment))->assertStatus(409);

    $this->actingAs($this->admin)->delete(route('segments.destroy', $papelaria))->assertRedirect(route('products.index'));
    expect(Segment::query()->whereKey($papelaria->id)->exists())->toBeFalse();
});

it('keeps the segment FK as a safety net', function () {
    Product::factory()->inSegment($this->segment)->create();

    expect(fn () => DB::table('segments')->where('id', $this->segment->id)->delete())->toThrow(QueryException::class);
});
