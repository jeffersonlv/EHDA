<?php

use App\Models\Company;
use App\Models\Product;
use App\Models\Supplier;
use App\Services\Suppliers\SupplierService;
use Illuminate\Support\Facades\DB;

// P2 (UX): apagar com "Desfazer" por 60 s (TrashService). Soft delete, isolamento entre empresas e limpeza.

it('apaga produto com aviso de desfazer e restaura dentro do prazo', function () {
    $company = Company::factory()->create();
    $cadastros = cadastrosFor($company, 'A');
    $this->actingAs(companyAdminFor($company));

    $this->delete(route('products.destroy', $cadastros['product']))
        ->assertRedirect(route('products.index'))
        ->assertSessionHas('undo', fn ($undo) => $undo['url'] === route('products.restore', $cadastros['product']));

    expect(Product::withTrashed()->find($cadastros['product']->id)->trashed())->toBeTrue();

    $this->post(route('products.restore', $cadastros['product']))
        ->assertRedirect(route('products.index'));

    expect(Product::find($cadastros['product']->id))->not->toBeNull();
});

it('não restaura depois do prazo', function () {
    $company = Company::factory()->create();
    $cadastros = cadastrosFor($company, 'A');
    $this->actingAs(companyAdminFor($company));

    $this->delete(route('products.destroy', $cadastros['product']));
    $this->travel(61)->seconds();

    $this->post(route('products.restore', $cadastros['product']))
        ->assertSessionHas('error', __('app.trash.expired'));

    expect(Product::withTrashed()->find($cadastros['product']->id)->trashed())->toBeTrue();
});

it('não deixa outra empresa restaurar um cadastro apagado (404)', function () {
    $companyA = Company::factory()->create();
    $companyB = Company::factory()->create();
    $cadastros = cadastrosFor($companyA, 'A');

    $this->actingAs(companyAdminFor($companyA));
    $this->delete(route('products.destroy', $cadastros['product']));

    $this->actingAs(companyAdminFor($companyB));
    $this->post(route('products.restore', $cadastros['product']))->assertNotFound();

    expect(Product::withoutGlobalScopes()->withTrashed()->find($cadastros['product']->id)->trashed())->toBeTrue();
});

it('um cadastro novo com o mesmo CNPJ apaga de vez o fornecedor na lixeira', function () {
    $company = Company::factory()->create();
    $this->actingAs(companyAdminFor($company));
    $old = Supplier::factory()->create(['company_id' => $company->id]);
    $cnpj = $old->getRawOriginal('cnpj');
    $old->delete();

    app(SupplierService::class)->save(new Supplier, ['name' => 'Novo', 'legal_name' => 'Novo Ltda', 'cnpj' => $cnpj, 'active' => true]);

    expect(Supplier::withTrashed()->where('cnpj', $cnpj)->count())->toBe(1);
    expect(Supplier::withTrashed()->find($old->id))->toBeNull();
});

it('o comando ehda:purge-trash apaga o que passou do prazo e mantém o recente', function () {
    $company = Company::factory()->create();
    $cadastros = cadastrosFor($company, 'A');
    $this->actingAs(companyAdminFor($company));
    $antigo = Product::factory()->inSegment($cadastros['segment'])->create(['company_id' => $company->id, 'name' => 'Antigo']);
    $recente = Product::factory()->inSegment($cadastros['segment'])->create(['company_id' => $company->id, 'name' => 'Recente']);
    $antigo->delete();
    $recente->delete();
    DB::table('products')->where('id', $antigo->id)->update(['deleted_at' => now()->subMinutes(5)]);

    $this->artisan('ehda:purge-trash')->assertSuccessful();

    expect(Product::withTrashed()->find($antigo->id))->toBeNull();
    expect(Product::withTrashed()->find($recente->id))->not->toBeNull();
});
