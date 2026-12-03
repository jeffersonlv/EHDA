<?php

use App\Models\Company;
use App\Models\Product;
use App\Models\Segment;
use Illuminate\Support\Facades\File;

/**
 * A02 (item 1): toda lista de seleção ganha a busca (x-picker) e o <select> nativo segue na página (sem JS tudo funciona).
 */
it('marks every <select> of every view with x-picker', function () {
    $missing = [];
    $total = 0;

    foreach (File::allFiles(resource_path('views')) as $file) {
        preg_match_all('/<select\b[^>]*>/s', $file->getContents(), $matches);
        foreach ($matches[0] as $tag) {
            $total++;
            if (! str_contains($tag, 'x-picker')) {
                $missing[] = $file->getRelativePathname().': '.substr($tag, 0, 60);
            }
        }
    }

    expect($total)->toBeGreaterThanOrEqual(30)->and($missing)->toBe([]);
});

it('renders x-form.select as a native select with the picker, keeping placeholder, required and disabled', function () {
    $html = (string) $this->withViewErrors([])->blade('<x-form.select name="kind" label="Tipo" :options="[\'a\' => \'Alfa\', \'b\' => \'Beta\']" value="b" placeholder="Escolha" required />');

    expect($html)->toContain('<select')->and($html)->toContain('x-picker')->and($html)->toContain('name="kind"')
        ->and($html)->toContain('required')->and($html)->toContain('<option value="">Escolha</option>')
        ->and($html)->toMatch('/<option value="b"[^>]*selected/');

    $disabled = (string) $this->withViewErrors([])->blade('<x-form.select name="kind" label="Tipo" :options="[]" disabled />');
    expect($disabled)->toContain('disabled');
});

it('keeps the native selects on the tender form and on the quotes filters, and tells the picker the empty label', function () {
    $company = Company::factory()->create();
    $admin = companyAdminFor($company);
    $segment = Segment::factory()->create(['company_id' => $company->id]);
    Product::factory()->inSegment($segment)->create(['name' => 'Detergente neutro']);

    $tender = $this->actingAs($admin)->get(route('tenders.create'))->assertOk()->getContent();
    expect($tender)->toContain('data-product-select')->and($tender)->toMatch('/<select[^>]*x-picker[^>]*name="items\[0\]\[product\]"|<select[^>]*name="items\[0\]\[product\]"[^>]*x-picker/')
        ->and($tender)->toContain('data-picker-empty="Nenhum resultado"');

    $quotes = $this->actingAs($admin)->get(route('quotes.index'))->assertOk()->getContent();
    expect($quotes)->toContain('<select x-picker id="product" name="product"')->and($quotes)->toContain('<select x-picker id="supplier" name="supplier"');
});
