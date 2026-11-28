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
| QA (M1): exclusão bloqueada, contato principal único, validações (CNPJ, UASG),
| busca com caracteres especiais e paginação com parâmetros estranhos.
*/

beforeEach(function () {
    Storage::fake('local');
    $this->company = Company::factory()->create();
    $this->admin = companyAdminFor($this->company);
});

function m1qaPrimaries(Supplier $supplier): int
{
    return SupplierContact::withoutGlobalScopes()->where('supplier_id', $supplier->id)->where('is_primary', true)->count();
}

function m1qaSupplierPayload(Supplier $supplier, array $contacts, mixed $primary = null): array
{
    $payload = ['name' => $supplier->name, 'legal_name' => $supplier->legal_name, 'cnpj' => $supplier->cnpj, 'contacts_sync' => 1];

    if ($contacts !== []) {
        $payload['contacts'] = $contacts;
    }

    if ($primary !== null) {
        $payload['primary_contact'] = $primary;
    }

    return $payload;
}

/**
 * HTML sem os <select> dos filtros (a lista de fornecedores tem o seletor de produtos).
 */
function m1qaWithoutSelects(string $html): string
{
    return (string) preg_replace('#<select\b.*?</select>#s', '', $html);
}

// --- Exclusão bloqueada ---

it('blocks deleting a segment with products: 409 in JSON, error flash in HTML, audit, nothing deleted', function () {
    $segment = Segment::factory()->create(['company_id' => $this->company->id, 'name' => 'Limpeza']);
    Product::factory()->count(3)->inSegment($segment)->create();

    $this->actingAs($this->admin)->deleteJson(route('segments.destroy', $segment))
        ->assertStatus(409)
        ->assertJsonPath('reasons.0', fn (string $reason) => str_contains($reason, '3'));

    $this->actingAs($this->admin)->from(route('products.index'))->delete(route('segments.destroy', $segment))
        ->assertRedirect(route('products.index'))
        ->assertSessionHas('error');

    $this->actingAs($this->admin)->get(route('products.index'))->assertSee('3 produtos', false);

    expect(Segment::query()->whereKey($segment->id)->exists())->toBeTrue()
        ->and(Product::query()->count())->toBe(3)
        ->and(AuditLog::query()->where('action', 'segments.delete_blocked')->count())->toBe(2)
        ->and(AuditLog::query()->where('action', 'segments.deleted')->count())->toBe(0);
});

it('deletes the segment after its products are moved to another one', function () {
    $from = Segment::factory()->create(['company_id' => $this->company->id, 'name' => 'De']);
    $to = Segment::factory()->create(['company_id' => $this->company->id, 'name' => 'Para']);
    $product = Product::factory()->inSegment($from)->create(['name' => 'Detergente']);

    $this->actingAs($this->admin)->put(route('products.update', $product), [
        'name' => 'Detergente', 'type' => 'product', 'segment' => $to->uuid,
    ])->assertSessionHasNoErrors();

    $this->actingAs($this->admin)->delete(route('segments.destroy', $from))->assertSessionHasNoErrors()->assertSessionMissing('error');

    expect(Segment::query()->pluck('name')->all())->toBe(['Para']);
});

it('deletes a public body, a product, a supplier and a document when nothing blocks them (M1 has no history yet)', function () {
    $r = cadastrosFor($this->company, 'Alfa');

    foreach ([
        route('public-bodies.destroy', $r['publicBody']), route('products.destroy', $r['product']),
        route('suppliers.destroy', $r['supplier']), route('documents.destroy', $r['document']),
    ] as $url) {
        $this->actingAs($this->admin)->delete($url)->assertRedirect()->assertSessionMissing('error');
    }

    expect(PublicBody::query()->count() + Product::query()->count() + Supplier::query()->count() + Document::query()->count())->toBe(0)
        ->and(SupplierContact::withoutGlobalScopes()->count())->toBe(0)
        ->and(DB::table('product_supplier')->count())->toBe(0);
    Storage::disk('local')->assertMissing($r['document']->path);
});

// --- Contato principal ---

it('keeps exactly one primary contact through a random sequence of edits', function () {
    $supplier = Supplier::factory()->create(['company_id' => $this->company->id]);
    mt_srand(20261128);

    for ($round = 0; $round < 25; $round++) {
        $existing = SupplierContact::withoutGlobalScopes()->where('supplier_id', $supplier->id)->orderBy('id')->get();
        $rows = [];

        foreach ($existing as $contact) {
            if (mt_rand(0, 3) > 0) { // mantém ~75%
                $rows[] = ['uuid' => $contact->uuid, 'name' => $contact->name, 'email' => 'c'.$contact->id.'@example.com'];
            }
        }

        for ($i = mt_rand(0, 2); $i > 0; $i--) {
            $rows[] = ['name' => "Novo {$round}-{$i}", 'phone' => '(11) 3333-'.mt_rand(1000, 9999)];
        }

        shuffle($rows);
        $rows = array_slice($rows, 0, 20);
        // Chaves não contíguas, como o Alpine manda.
        $keyed = [];
        foreach ($rows as $i => $row) {
            $keyed['k'.($i * 3 + 1)] = $row;
        }

        $primary = $rows === [] || mt_rand(0, 2) === 0 ? null : array_keys($keyed)[mt_rand(0, count($rows) - 1)];

        $this->actingAs($this->admin)->put(route('suppliers.update', $supplier), m1qaSupplierPayload($supplier, $keyed, $primary))
            ->assertSessionHasNoErrors();

        $count = SupplierContact::withoutGlobalScopes()->where('supplier_id', $supplier->id)->count();
        expect($count)->toBe(count($rows), "round {$round}")
            ->and(m1qaPrimaries($supplier))->toBe($count === 0 ? 0 : 1, "round {$round}");

        if ($primary !== null) {
            $expected = $keyed[$primary]['uuid'] ?? null;
            $actual = SupplierContact::withoutGlobalScopes()->where('supplier_id', $supplier->id)->where('is_primary', true)->first();

            if ($expected !== null) {
                expect($actual->uuid)->toBe($expected, "round {$round}");
            } else {
                expect($actual->name)->toBe($keyed[$primary]['name'], "round {$round}");
            }
        }
    }
});

it('refuses to mark a contact as primary through an injected is_primary field or an out-of-range index', function () {
    $supplier = Supplier::factory()->create(['company_id' => $this->company->id]);

    $this->actingAs($this->admin)->put(route('suppliers.update', $supplier), m1qaSupplierPayload($supplier, [
        ['name' => 'A', 'email' => 'a@example.com', 'is_primary' => 1],
        ['name' => 'B', 'email' => 'b@example.com', 'is_primary' => 1],
    ]))->assertSessionHasErrors();

    $this->actingAs($this->admin)->put(route('suppliers.update', $supplier), m1qaSupplierPayload($supplier, [
        ['name' => 'A', 'email' => 'a@example.com'],
    ], 5))->assertSessionHasErrors('primary_contact');

    $this->actingAs($this->admin)->put(route('suppliers.update', $supplier), m1qaSupplierPayload($supplier, [
        ['name' => 'A', 'email' => 'a@example.com'],
    ], -1))->assertSessionHasErrors('primary_contact');

    expect(SupplierContact::withoutGlobalScopes()->where('supplier_id', $supplier->id)->count())->toBe(0);
});

it('does not touch contacts when the form does not carry the contacts section, and removes all with contacts_sync', function () {
    $supplier = Supplier::factory()->create(['company_id' => $this->company->id]);
    SupplierContact::factory()->primary()->create(['supplier_id' => $supplier->id]);
    SupplierContact::factory()->create(['supplier_id' => $supplier->id]);

    $this->actingAs($this->admin)->put(route('suppliers.update', $supplier), [
        'name' => 'Novo nome', 'legal_name' => $supplier->legal_name, 'cnpj' => $supplier->cnpj,
    ])->assertSessionHasNoErrors();
    expect(SupplierContact::withoutGlobalScopes()->where('supplier_id', $supplier->id)->count())->toBe(2)
        ->and(m1qaPrimaries($supplier))->toBe(1);

    $this->actingAs($this->admin)->put(route('suppliers.update', $supplier), m1qaSupplierPayload($supplier, []))
        ->assertSessionHasNoErrors();
    expect(SupplierContact::withoutGlobalScopes()->where('supplier_id', $supplier->id)->count())->toBe(0)
        ->and(m1qaPrimaries($supplier))->toBe(0);
});

// --- Validações ---

it('validates the CNPJ (alphanumeric, lowercase, masks, repeated chars, letters in the check digits)', function (string $cnpj, bool $ok) {
    $response = $this->actingAs($this->admin)->post(route('suppliers.store'), [
        'name' => 'X', 'legal_name' => 'X Ltda', 'cnpj' => $cnpj,
    ]);

    $ok ? $response->assertSessionHasNoErrors() : $response->assertSessionHasErrors('cnpj');
})->with([
    'alphanumeric masked' => ['12.ABC.345/01DE-35', true],
    'alphanumeric lowercase with spaces' => [' 12abc345 01de35 ', true],
    'numeric' => ['11222333000181', true],
    'all zeros' => ['00.000.000/0000-00', false],
    'all same letter' => ['AAAAAAAAAAAAAA', false],
    'letters in check digits' => ['12ABC34501DEAB', false],
    '13 chars' => ['1122233300018', false],
    '15 chars' => ['112223330001810', false],
    'other separators' => ['11,222,333_0001+81', false],
    'unicode digits' => ['١١٢٢٢٣٣٣٠٠٠١٨١', false],
]);

it('allows the same alphanumeric CNPJ in two companies but not twice (masked/unmasked/lowercase) in one', function () {
    $other = Company::factory()->create();
    Supplier::factory()->create(['company_id' => $other->id, 'cnpj' => '12ABC34501DE35']);

    $this->actingAs($this->admin)->post(route('suppliers.store'), ['name' => 'X', 'legal_name' => 'X', 'cnpj' => '12.abc.345/01de-35'])
        ->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post(route('suppliers.store'), ['name' => 'Y', 'legal_name' => 'Y', 'cnpj' => '12ABC34501DE35'])
        ->assertSessionHasErrors('cnpj');

    expect(Supplier::withoutGlobalScopes()->where('cnpj', '12ABC34501DE35')->count())->toBe(2);
});

it('validates the UASG and keeps it unique per company only', function (string $uasg, bool $ok) {
    $other = Company::factory()->create();
    PublicBody::factory()->create(['company_id' => $other->id, 'uasg' => '160001']);

    $response = $this->actingAs($this->admin)->post(route('public-bodies.store'), ['name' => 'Órgão', 'buying_unit' => 'Unidade', 'uasg' => $uasg]);

    $ok ? $response->assertSessionHasNoErrors() : $response->assertSessionHasErrors('uasg');
})->with([
    'same as other company' => ['160001', true],
    'surrounding spaces (trimmed)' => ['  160002 ', true],
    'with trailing newline' => ["160003\n", true],
    'five digits' => ['12345', false],
    'seven digits' => ['1234567', false],
    'letters' => ['12345A', false],
    'internal space' => ['123 456', false],
    'unicode digits' => ['١٢٣٤٥٦', false],
    'empty' => ['', false],
]);

it('stores the trimmed UASG and refuses a duplicate that differs only by spaces', function () {
    $this->actingAs($this->admin)->post(route('public-bodies.store'), ['name' => 'A', 'buying_unit' => 'U', 'uasg' => ' 160010 ']);
    $this->actingAs($this->admin)->post(route('public-bodies.store'), ['name' => 'B', 'buying_unit' => 'U', 'uasg' => '160010'])
        ->assertSessionHasErrors('uasg');

    expect(PublicBody::query()->pluck('uasg')->all())->toBe(['160010']);
});

it('refuses a UASG sent as an array without a 500', function () {
    $this->actingAs($this->admin)->post(route('public-bodies.store'), ['name' => 'A', 'buying_unit' => 'U', 'uasg' => ['160010']])
        ->assertSessionHasErrors('uasg');
});

// --- Busca com caracteres especiais ---

it('treats % _ ! \\ and quotes as literal characters in every list search', function (string $term, string $hit) {
    $names = ['Desconto 100% garantido', 'Item_especial', 'Atenção! Frágil', 'Barra \\ invertida', "Copo d'água", 'Comum'];

    PublicBody::query()->getModel()::unguarded(function () use ($names) {
        foreach ($names as $i => $name) {
            PublicBody::factory()->create(['company_id' => $this->company->id, 'name' => $name, 'uasg' => sprintf('%06d', 100 + $i)]);
            Supplier::factory()->create(['company_id' => $this->company->id, 'name' => $name]);
            Document::factory()->create(['company_id' => $this->company->id, 'name' => $name]);
        }
    });
    $segment = Segment::factory()->create(['company_id' => $this->company->id]);
    foreach ($names as $name) {
        Product::factory()->inSegment($segment)->create(['name' => $name]);
    }

    foreach (['public-bodies', 'products', 'suppliers', 'documents'] as $prefix) {
        $response = $this->actingAs($this->admin)->get(route("{$prefix}.index", ['q' => $term]))->assertOk();
        $response->assertSee($hit);

        foreach (array_diff($names, [$hit]) as $other) {
            expect(str_contains(m1qaWithoutSelects($response->getContent()), e($other)))->toBeFalse("{$prefix}: '{$term}' found '{$other}'");
        }

        $csv = $this->actingAs($this->admin)->get(route("{$prefix}.export", ['q' => $term]))->assertOk()->streamedContent();
        expect(substr_count($csv, "\n"))->toBe(2, "{$prefix} export for '{$term}'");
    }
})->with([
    'percent' => ['%', 'Desconto 100% garantido'],
    'underscore' => ['_', 'Item_especial'],
    'escape char' => ['!', 'Atenção! Frágil'],
    'backslash' => ['\\', 'Barra \\ invertida'],
    'quote' => ["'", "Copo d'água"],
    'accented' => ['água', "Copo d'água"],
]);

// --- Paginação e parâmetros estranhos ---

it('never answers 500 for odd list parameters', function (array $query) {
    foreach (['public-bodies', 'products', 'suppliers', 'documents'] as $prefix) {
        foreach (['index', 'export'] as $action) {
            $status = $this->actingAs($this->admin)->get(route("{$prefix}.{$action}", $query))->getStatusCode();
            expect($status)->toBeLessThan(500, "{$prefix}.{$action} ".json_encode($query));
        }
    }
})->with([
    'page 0' => [['page' => 0]],
    'page text' => [['page' => 'abc']],
    'page huge' => [['page' => PHP_INT_MAX]],
    'page beyond' => [['page' => 999]],
    'q array' => [['q' => ['a']]],
    'q 101 chars' => [['q' => str_repeat('a', 101)]],
    'segment not uuid' => [['segment' => 'x']],
    'status invalid' => [['status' => 'all']],
    'type invalid' => [['type' => 'robot']],
    'null byte' => [['q' => "a\0b"]],
]);

it('paginates 20 per page in every list and keeps the filters on the next link', function () {
    $segment = Segment::factory()->create(['company_id' => $this->company->id]);
    for ($i = 1; $i <= 21; $i++) {
        $name = sprintf('Filtro %02d', $i);
        PublicBody::factory()->create(['company_id' => $this->company->id, 'name' => $name, 'uasg' => sprintf('%06d', $i)]);
        Supplier::factory()->create(['company_id' => $this->company->id, 'name' => $name]);
        Document::factory()->create(['company_id' => $this->company->id, 'name' => $name, 'valid_until' => null]);
        Product::factory()->inSegment($segment)->create(['name' => $name]);
    }

    foreach (['public-bodies', 'products', 'suppliers', 'documents'] as $prefix) {
        $first = $this->actingAs($this->admin)->get(route("{$prefix}.index", ['q' => 'Filtro']))->assertOk();
        $html = m1qaWithoutSelects($first->getContent());
        expect(str_contains($html, 'Filtro 20'))->toBeTrue($prefix)
            ->and(str_contains($html, 'Filtro 21'))->toBeFalse($prefix);
        $first->assertSee('q=Filtro&amp;page=2', false);

        $second = m1qaWithoutSelects($this->actingAs($this->admin)->get(route("{$prefix}.index", ['q' => 'Filtro', 'page' => 2]))->assertOk()->getContent());
        expect(str_contains($second, 'Filtro 21'))->toBeTrue($prefix)
            ->and(str_contains($second, 'Filtro 01'))->toBeFalse($prefix);

        // Export ignora a página: as 21 linhas.
        $csv = $this->actingAs($this->admin)->get(route("{$prefix}.export", ['q' => 'Filtro', 'page' => 2]))->streamedContent();
        expect(substr_count($csv, 'Filtro '))->toBe(21, $prefix);
    }
});
