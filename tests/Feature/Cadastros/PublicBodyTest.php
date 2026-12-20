<?php

use App\Models\Company;
use App\Models\PublicBody;
use App\Models\Subscription;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    $this->company = Company::factory()->create();
    $this->admin = companyAdminFor($this->company);
});

it('creates, edits and deletes a public body', function () {
    $this->actingAs($this->admin)->get(route('public-bodies.create'))->assertOk()
        ->assertDontSee('name="uasg"', false)->assertDontSee('name="buying_unit"', false);

    $this->actingAs($this->admin)->post(route('public-bodies.store'), ['name' => 'Prefeitura de Nova Aurora'])
        ->assertRedirect(route('public-bodies.index'))->assertSessionHas('status', __('public_bodies.flash.created'));

    $body = PublicBody::query()->firstOrFail();

    $this->actingAs($this->admin)->get(route('public-bodies.edit', $body))->assertOk()->assertSee('Prefeitura de Nova Aurora');

    $this->actingAs($this->admin)->put(route('public-bodies.update', $body), ['name' => 'Prefeitura de Nova Aurora do Sul'])
        ->assertRedirect(route('public-bodies.index'));
    expect($body->fresh()->name)->toBe('Prefeitura de Nova Aurora do Sul');

    $this->actingAs($this->admin)->delete(route('public-bodies.destroy', $body))->assertRedirect(route('public-bodies.index'));
    expect(PublicBody::query()->count())->toBe(0);
});

it('has no UASG or buying unit columns any more', function () {
    expect(Schema::hasColumns('public_bodies', ['uasg']))->toBeFalse()
        ->and(Schema::hasColumns('public_bodies', ['buying_unit']))->toBeFalse();
});

it('ignores a UASG or buying unit sent to a public body', function () {
    $this->actingAs($this->admin)->post(route('public-bodies.store'), ['name' => 'X', 'buying_unit' => 'Y', 'uasg' => '158731'])
        ->assertSessionHasNoErrors();

    expect(PublicBody::query()->sole()->getAttributes())->not->toHaveKeys(['uasg', 'buying_unit']);
});

it('searches by name, escaping wildcards', function () {
    PublicBody::factory()->create(['company_id' => $this->company->id, 'name' => 'Hospital Regional']);
    PublicBody::factory()->create(['company_id' => $this->company->id, 'name' => 'Câmara Municipal']);

    $this->actingAs($this->admin)->get(route('public-bodies.index', ['q' => 'hospital']))->assertSee('Hospital Regional')->assertDontSee('Câmara Municipal');
    $this->actingAs($this->admin)->get(route('public-bodies.index', ['q' => '%']))->assertDontSee('Câmara Municipal')->assertSee(__('public_bodies.empty_search'));
    $this->actingAs($this->admin)->get(route('public-bodies.index', ['q' => '_']))->assertDontSee('Hospital Regional');
});

it('paginates 20 per page keeping the query string', function () {
    PublicBody::factory()->count(25)->sequence(fn ($sequence) => ['name' => 'Órgão repetido '.$sequence->index])->create(['company_id' => $this->company->id]);

    $html = $this->actingAs($this->admin)->get(route('public-bodies.index', ['q' => 'repetido']))->assertOk()->getContent();

    expect(preg_match_all('~Órgão repetido \d+</strong>~', $html))->toBe(20)
        ->and($html)->toContain('q=repetido&amp;page=2')
        ->and($html)->toContain('25 órgãos');

    $page2 = $this->actingAs($this->admin)->get(route('public-bodies.index', ['q' => 'repetido', 'page' => 2]))->getContent();
    expect(preg_match_all('~Órgão repetido \d+</strong>~', $page2))->toBe(5);
});

it('shows the empty state with a call to action', function () {
    $this->actingAs($this->admin)->get(route('public-bodies.index'))
        ->assertSee(__('public_bodies.empty_title'))
        ->assertSee(route('public-bodies.create'), false);
});

it('puts the body name into the AI prompt tip on edit, and keeps the placeholder on create', function () {
    $planWithAi = collect(config('plans.plans'))->filter(fn ($plan) => ($plan['mcp'] ?? false) === true)->keys()->first();
    (new Subscription)->forceFill([
        'company_id' => $this->company->getKey(),
        'plan' => $planWithAi,
        'status' => 'active',
        'source' => 'manual',
        'current_period_end' => now()->addMonth(),
    ])->save();

    $body = PublicBody::factory()->for($this->company)->create(['name' => 'Prefeitura de Nova Aurora']);

    $this->actingAs($this->admin)->get(route('public-bodies.edit', $body))->assertOk()
        ->assertSee('Pesquise na internet sobre Prefeitura de Nova Aurora e traga', false)
        ->assertDontSee('[nome do órgão]', false);

    $this->actingAs($this->admin)->get(route('public-bodies.create'))->assertOk()
        ->assertSee('Pesquise na internet sobre [nome do órgão] e traga', false);
});

it('escapes the body name in the AI prompt tip on edit', function () {
    $planWithAi = collect(config('plans.plans'))->filter(fn ($plan) => ($plan['mcp'] ?? false) === true)->keys()->first();
    (new Subscription)->forceFill([
        'company_id' => $this->company->getKey(),
        'plan' => $planWithAi,
        'status' => 'active',
        'source' => 'manual',
        'current_period_end' => now()->addMonth(),
    ])->save();

    $body = PublicBody::factory()->for($this->company)->create(['name' => '<script>alert(1)</script>']);

    $this->actingAs($this->admin)->get(route('public-bodies.edit', $body))->assertOk()
        ->assertDontSee('<script>alert(1)</script>', false)
        ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
});
