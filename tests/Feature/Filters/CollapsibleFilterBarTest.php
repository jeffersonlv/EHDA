<?php

use App\Models\Company;
use App\Models\Product;

// Filtros recolhíveis no celular: toda barra de filtros tem o botão e começa recolhida.
beforeEach(function () {
    $this->company = Company::factory()->create();
    $this->admin = companyAdminFor($this->company);
});

it('renders the collapsible filter bar on list pages', function (string $route) {
    $html = $this->actingAs($this->admin)->get(route($route))->assertOk()->getContent();

    expect($html)
        ->toContain('x-data="filterBar"')
        ->toContain(':data-collapsed="isCollapsed()"')
        ->toContain('class="filter-toggle"');
})->with([
    'public bodies' => 'public-bodies.index',
    'tenders' => 'tenders.index',
    'quotes' => 'quotes.index',
    'suppliers' => 'suppliers.index',
    'products' => 'products.index',
]);

it('marks both date filters as one group so the badge counts a date range once', function () {
    $html = $this->actingAs($this->admin)->get(route('quotes.index', ['from' => '2026-01-01', 'to' => '2026-02-01']))->assertOk()->getContent();

    expect(substr_count($html, 'data-filter-group="date"'))->toBe(2);
});

it('renders the collapsible filter on the quote create screen', function () {
    $product = Product::factory()->for($this->company)->create();

    $html = $this->actingAs($this->admin)->get(route('quotes.create', ['product' => $product->uuid]))->assertOk()->getContent();

    expect($html)
        ->toContain('filter-panel')
        ->toContain('x-data="filterBar"')
        ->toContain('class="filter-toggle filter-toggle-inset"');
});
