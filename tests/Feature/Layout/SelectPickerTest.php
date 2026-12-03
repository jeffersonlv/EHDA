<?php

use App\Models\Company;
use App\Models\Product;
use App\Models\Segment;
use Illuminate\Support\Facades\File;

/**
 * A02 (item 1): toda lista de seleção ganha a busca (x-picker) e o <select> nativo segue na página (sem JS tudo funciona).
 */
/**
 * Fim da tag <select ...>: ignora ">" dentro de aspas, de {{ }} / {!! !!} e de diretivas @nome(...).
 */
function selectTags(string $source): array
{
    $tags = [];
    $length = strlen($source);

    for ($pos = 0; ($start = strpos($source, '<select', $pos)) !== false; $pos = $start + 7) {
        if (! preg_match('/[\s>]/', $source[$start + 7] ?? '')) {
            continue; // <selection…>
        }
        $quote = null;
        $paren = 0;
        for ($i = $start + 7; $i < $length; $i++) {
            $char = $source[$i];
            if ($quote !== null) {
                $quote = $char === $quote ? null : $quote;
            } elseif (str_starts_with(substr($source, $i, 3), '{!!') || str_starts_with(substr($source, $i, 2), '{{')) {
                $i = strpos($source, str_starts_with(substr($source, $i, 3), '{!!') ? '!!}' : '}}', $i) + 1;
            } elseif ($char === '"' || $char === "'") {
                $quote = $char;
            } elseif ($char === '(') {
                $paren++;
            } elseif ($char === ')') {
                $paren--;
            } elseif ($char === '>' && $paren <= 0) {
                break;
            }
        }
        $tags[] = substr($source, $start, $i - $start + 1);
    }

    return $tags;
}

it('marks every <select> of every view with x-picker (tags parsed with quotes, Blade echoes and directives balanced)', function () {
    $missing = [];
    $total = 0;

    foreach (File::allFiles(resource_path('views')) as $file) {
        $source = $file->getContents();
        $tags = selectTags($source);
        // Nenhuma tag pode ter sido cortada nem perdida pelo parser.
        expect(count($tags))->toBe(preg_match_all('/<select[\s>]/', $source), $file->getRelativePathname());
        foreach ($tags as $tag) {
            $total++;
            if (! preg_match('/\sx-picker(\s|>|=)/', $tag)) {
                $missing[] = $file->getRelativePathname().': '.substr($tag, 0, 60);
            }
        }
    }

    expect($total)->toBeGreaterThan(0)->and($missing)->toBe([]);
});

it('renders pages whose every <select> carries x-picker in the final HTML', function () {
    $company = Company::factory()->create();
    $admin = companyAdminFor($company);

    foreach (['tenders.create', 'quotes.index', 'price-simulations.saved', 'products.index', 'documents.index'] as $route) {
        $dom = new DOMDocument;
        @$dom->loadHTML($this->actingAs($admin)->get(route($route))->assertOk()->getContent());
        $selects = $dom->getElementsByTagName('select');
        expect($selects->length)->toBeGreaterThan(0, $route);
        foreach ($selects as $select) {
            expect($select->hasAttribute('x-picker'))->toBeTrue($route.' #'.$select->getAttribute('id'));
        }
    }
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
