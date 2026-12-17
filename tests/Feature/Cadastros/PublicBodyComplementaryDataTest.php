<?php

use App\Models\Company;
use App\Models\PublicBody;

beforeEach(function () {
    $this->company = Company::factory()->create();
    $this->admin = companyAdminFor($this->company);
});

it('saves a public body with only the name and no warnings', function () {
    $this->actingAs($this->admin)->post(route('public-bodies.store'), ['name' => 'Prefeitura de Nova Aurora'])
        ->assertRedirect(route('public-bodies.index'))
        ->assertSessionMissing('warning');

    expect(PublicBody::query()->sole()->cnpj)->toBeNull();
});

it('stores the complementary data and keeps the CNPJ digits only', function () {
    $this->actingAs($this->admin)->post(route('public-bodies.store'), [
        'name' => 'Prefeitura de Nova Aurora',
        'cnpj' => '11.222.333/0001-81',
        'sphere' => 'municipal',
        'power' => 'executivo',
        'state' => 'MG',
        'city' => 'Nova Aurora',
        'address' => 'Praça Central, 10',
        'phone' => '(31) 3333-4444',
        'email' => 'compras@novaaurora.mg.gov.br',
        'responsible_name' => 'Maria Silva',
        'responsible_contact' => 'maria@novaaurora.mg.gov.br',
        'purchase_portal' => 'https://compras.novaaurora.mg.gov.br',
        'notes' => 'Pagamento em 30 dias.',
    ])->assertRedirect(route('public-bodies.index'))->assertSessionHasNoErrors()->assertSessionMissing('warning');

    $body = PublicBody::query()->sole();

    expect($body->cnpj)->toBe('11222333000181')
        ->and($body->sphere)->toBe('municipal')
        ->and($body->state)->toBe('MG')
        ->and($body->notes)->toBe('Pagamento em 30 dias.');
});

it('accepts an alphanumeric CNPJ', function () {
    $this->actingAs($this->admin)->post(route('public-bodies.store'), ['name' => 'Órgão Alfa', 'cnpj' => 'ab.cde.fgh/0001-'])
        ->assertSessionHasNoErrors();

    expect(PublicBody::query()->sole()->cnpj)->toBe('ABCDEFGH0001');
});

it('warns about an invalid check digit but still saves', function () {
    $this->actingAs($this->admin)->post(route('public-bodies.store'), ['name' => 'Órgão X', 'cnpj' => '11222333000182'])
        ->assertRedirect(route('public-bodies.index'))
        ->assertSessionHas('warning', __('public_bodies.warnings.cnpj_invalid'));

    expect(PublicBody::query()->where('name', 'Órgão X')->exists())->toBeTrue();
});

it('warns about a CNPJ already used by another public body of the company but still saves', function () {
    PublicBody::factory()->create(['company_id' => $this->company->id, 'name' => 'Câmara Municipal', 'cnpj' => '11222333000181']);

    $this->actingAs($this->admin)->post(route('public-bodies.store'), ['name' => 'Prefeitura', 'cnpj' => '11.222.333/0001-81'])
        ->assertRedirect(route('public-bodies.index'))
        ->assertSessionHas('warning', __('public_bodies.warnings.cnpj_duplicate', ['name' => 'Câmara Municipal']));

    expect(PublicBody::query()->where('name', 'Prefeitura')->exists())->toBeTrue();
});

it('does not warn about the same CNPJ when another company uses it', function () {
    $other = Company::factory()->create();
    PublicBody::factory()->create(['company_id' => $other->id, 'name' => 'Órgão de outra empresa', 'cnpj' => '11222333000181']);

    $this->actingAs($this->admin)->post(route('public-bodies.store'), ['name' => 'Prefeitura', 'cnpj' => '11222333000181'])
        ->assertSessionMissing('warning');

    expect(PublicBody::query()->where('company_id', $this->company->id)->sole()->cnpj)->toBe('11222333000181');
});

it('does not warn about the body itself when it keeps its own CNPJ on update', function () {
    $body = PublicBody::factory()->create(['company_id' => $this->company->id, 'name' => 'Órgão Y', 'cnpj' => '11222333000181']);

    $this->actingAs($this->admin)->put(route('public-bodies.update', $body), ['name' => 'Órgão Y', 'cnpj' => '11222333000181'])
        ->assertSessionMissing('warning');
});

it('rejects an unknown sphere, power or state', function () {
    $this->actingAs($this->admin)->post(route('public-bodies.store'), ['name' => 'Órgão Z', 'sphere' => 'galactico', 'state' => 'XX', 'power' => 'x'])
        ->assertSessionHasErrors(['sphere', 'state', 'power']);

    expect(PublicBody::query()->count())->toBe(0);
});

it('filters the list by sphere and UF', function () {
    PublicBody::factory()->create(['company_id' => $this->company->id, 'name' => 'Órgão Federal Alfa', 'sphere' => 'federal', 'state' => 'DF']);
    PublicBody::factory()->create(['company_id' => $this->company->id, 'name' => 'Órgão Municipal Beta', 'sphere' => 'municipal', 'state' => 'MG']);

    $this->actingAs($this->admin)->get(route('public-bodies.index', ['sphere' => 'federal']))
        ->assertSee('Órgão Federal Alfa')->assertDontSee('Órgão Municipal Beta');
    $this->actingAs($this->admin)->get(route('public-bodies.index', ['state' => 'MG']))
        ->assertSee('Órgão Municipal Beta')->assertDontSee('Órgão Federal Alfa');
    $this->actingAs($this->admin)->get(route('public-bodies.index', ['sphere' => 'federal', 'state' => 'MG']))
        ->assertDontSee('Órgão Municipal Beta')->assertDontSee('Órgão Federal Alfa');
});

it('keeps the complementary block collapsed and shows the organ prompt tip', function () {
    $html = $this->actingAs($this->admin)->get(route('public-bodies.create'))->assertOk()->getContent();

    expect($html)->toContain('<details class="card"')
        ->and($html)->not->toContain('<details class="card" open')
        ->and($html)->toContain('name="cnpj"')
        ->and($html)->toContain('x-cnpj-mask');
});

it('does not let another company edit or view its public body (404)', function () {
    $other = Company::factory()->create();
    $body = PublicBody::factory()->create(['company_id' => $other->id, 'cnpj' => '11222333000181']);

    $this->actingAs($this->admin)->get(route('public-bodies.edit', $body))->assertNotFound();
    $this->actingAs($this->admin)->put(route('public-bodies.update', $body), ['name' => 'Invadido', 'cnpj' => '11222333000181'])->assertNotFound();

    expect($body->fresh()->name)->not->toBe('Invadido');
});
