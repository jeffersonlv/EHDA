<?php

use App\Models\Company;
use App\Models\PublicBody;

beforeEach(function () {
    $this->company = Company::factory()->create();
    $this->admin = companyAdminFor($this->company);
});

it('creates, edits and deletes a public body', function () {
    $this->actingAs($this->admin)->get(route('public-bodies.create'))->assertOk()->assertSee(__('public_bodies.help_uasg'));

    $this->actingAs($this->admin)->post(route('public-bodies.store'), [
        'name' => 'Prefeitura de Nova Aurora', 'buying_unit' => 'Secretaria de Saúde', 'uasg' => ' 985230 ',
    ])->assertRedirect(route('public-bodies.index'))->assertSessionHas('status', __('public_bodies.flash.created'));

    $body = PublicBody::query()->firstOrFail();
    expect($body->uasg)->toBe('985230');

    $this->actingAs($this->admin)->get(route('public-bodies.edit', $body))->assertOk()->assertSee('Prefeitura de Nova Aurora');

    $this->actingAs($this->admin)->put(route('public-bodies.update', $body), [
        'name' => 'Prefeitura de Nova Aurora do Sul', 'buying_unit' => 'Secretaria de Saúde', 'uasg' => '985230',
    ])->assertRedirect(route('public-bodies.index'));
    expect($body->fresh()->name)->toBe('Prefeitura de Nova Aurora do Sul');

    $this->actingAs($this->admin)->delete(route('public-bodies.destroy', $body))->assertRedirect(route('public-bodies.index'));
    expect(PublicBody::query()->count())->toBe(0);
});

it('requires a UASG with exactly 6 digits', function (string $uasg) {
    $this->actingAs($this->admin)->post(route('public-bodies.store'), ['name' => 'X', 'buying_unit' => 'Y', 'uasg' => $uasg])
        ->assertSessionHasErrors(['uasg' => 'A UASG deve ter 6 dígitos.']);
})->with(['12345', '1234567', '12345a', 'abcdef']);

it('refuses a duplicated UASG in the same company', function () {
    PublicBody::factory()->create(['company_id' => $this->company->id, 'uasg' => '158731']);

    $this->actingAs($this->admin)->post(route('public-bodies.store'), ['name' => 'X', 'buying_unit' => 'Y', 'uasg' => '158731'])
        ->assertSessionHasErrors('uasg');

    // A própria linha pode ser salva de novo com a mesma UASG.
    $body = PublicBody::withoutGlobalScopes()->where('uasg', '158731')->first();
    $this->actingAs($this->admin)->put(route('public-bodies.update', $body), ['name' => 'Z', 'buying_unit' => 'Y', 'uasg' => '158731'])
        ->assertSessionHasNoErrors();
});

it('searches by name, buying unit and UASG, escaping wildcards', function () {
    PublicBody::factory()->create(['company_id' => $this->company->id, 'name' => 'Hospital Regional', 'buying_unit' => 'Diretoria', 'uasg' => '925590']);
    PublicBody::factory()->create(['company_id' => $this->company->id, 'name' => 'Câmara Municipal', 'buying_unit' => 'Setor de Licitações', 'uasg' => '927405']);

    $this->actingAs($this->admin)->get(route('public-bodies.index', ['q' => 'hospital']))->assertSee('Hospital Regional')->assertDontSee('Câmara Municipal');
    $this->actingAs($this->admin)->get(route('public-bodies.index', ['q' => 'Licitações']))->assertSee('Câmara Municipal')->assertDontSee('Hospital Regional');
    $this->actingAs($this->admin)->get(route('public-bodies.index', ['q' => '9274']))->assertSee('Câmara Municipal')->assertDontSee('Hospital Regional');
    $this->actingAs($this->admin)->get(route('public-bodies.index', ['q' => '%']))->assertDontSee('Câmara Municipal')->assertSee(__('public_bodies.empty_search'));
    $this->actingAs($this->admin)->get(route('public-bodies.index', ['q' => '_']))->assertDontSee('Hospital Regional');
});

it('paginates 20 per page keeping the query string', function () {
    PublicBody::factory()->count(25)->create(['company_id' => $this->company->id, 'name' => 'Órgão repetido']);

    $html = $this->actingAs($this->admin)->get(route('public-bodies.index', ['q' => 'repetido']))->assertOk()->getContent();

    expect(substr_count($html, 'Órgão repetido</strong>'))->toBe(20)
        ->and($html)->toContain('q=repetido&amp;page=2')
        ->and($html)->toContain('25 órgãos');

    $page2 = $this->actingAs($this->admin)->get(route('public-bodies.index', ['q' => 'repetido', 'page' => 2]))->getContent();
    expect(substr_count($page2, 'Órgão repetido</strong>'))->toBe(5);
});

it('shows the empty state with a call to action', function () {
    $this->actingAs($this->admin)->get(route('public-bodies.index'))
        ->assertSee(__('public_bodies.empty_title'))
        ->assertSee(route('public-bodies.create'), false);
});
