<?php

use App\Models\Company;
use App\Models\Pncp\PublicNotice;
use App\Models\PublicNoticeFavorite;
use App\Services\Addons\ModuleActivation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/*
| Favoritos de licitações abertas (ADR-0003, ADR-0023). A empresa favorita; opcionalmente só alguns usuários veem.
*/

beforeEach(function () {
    Artisan::call('migrate:fresh', [
        '--database' => 'pncp',
        '--path' => 'database/migrations/pncp',
        '--force' => true,
    ]);
});

function favNotice(array $attributes = []): PublicNotice
{
    return PublicNotice::query()->create(array_merge([
        'uuid' => (string) Str::uuid(),
        'pncp_control_number' => (string) Str::uuid(),
        'org_cnpj' => '11111111000111',
        'org_name' => 'PREFEITURA EXEMPLO',
        'uf' => 'SP',
        'modality_code' => 6,
        'modality_name' => 'Pregão - Eletrônico',
        'year' => 2026,
        'sequence' => random_int(1, 999999),
        'object' => 'Aquisição de material de escritório',
        'estimated_value' => 1000,
        'proposals_close_at' => CarbonImmutable::now()->addDays(5),
        'is_valid' => true,
        'pncp_url' => 'https://pncp.gov.br/app/editais/11111111000111/2026/1',
    ], $attributes));
}

function enableNotices(Company $company): void
{
    app(ModuleActivation::class)->set($company, 'public_notices', true, platformAdmin());
}

it('lets the whole company see a favorite that has no audience', function () {
    $company = Company::factory()->create();
    enableNotices($company);
    $admin = companyAdminFor($company);
    $member = memberFor($company, 'operator');
    $notice = favNotice();

    $this->actingAs($admin)->post(route('public-notices.favorite', $notice->uuid))->assertRedirect();

    $this->actingAs($member)->get(route('public-notices.favorites'))
        ->assertOk()
        ->assertSee($notice->object);
});

it('shows a favorite only to the users in its audience', function () {
    $company = Company::factory()->create();
    enableNotices($company);
    $admin = companyAdminFor($company);
    $chosen = memberFor($company, 'operator');
    $other = memberFor($company, 'operator');
    $notice = favNotice();

    $this->actingAs($admin)->post(route('public-notices.favorite', $notice->uuid), [
        'audience_set' => 1,
        'audience' => [$chosen->id],
    ])->assertRedirect();

    $this->actingAs($chosen)->get(route('public-notices.favorites'))->assertSee($notice->object);
    $this->actingAs($other)->get(route('public-notices.favorites'))->assertDontSee($notice->object);
});

it('keeps the current audience when the favorite is saved again without one', function () {
    $company = Company::factory()->create();
    enableNotices($company);
    $admin = companyAdminFor($company);
    $chosen = memberFor($company, 'operator');
    $notice = favNotice();

    $this->actingAs($admin)->post(route('public-notices.favorite', $notice->uuid), [
        'audience_set' => 1,
        'audience' => [$chosen->id],
    ]);
    $this->actingAs($admin)->post(route('public-notices.favorite', $notice->uuid));

    expect(PublicNoticeFavorite::query()->firstOrFail()->users()->pluck('users.id')->all())->toBe([$chosen->id]);
});

it('removes the favorite for everyone', function () {
    $company = Company::factory()->create();
    enableNotices($company);
    $admin = companyAdminFor($company);
    $member = memberFor($company, 'operator');
    $notice = favNotice();

    $this->actingAs($admin)->post(route('public-notices.favorite', $notice->uuid));
    $this->actingAs($member)->delete(route('public-notices.unfavorite', $notice->uuid))->assertRedirect();

    expect(PublicNoticeFavorite::query()->count())->toBe(0);
});

it('never shows or changes another company favorites', function () {
    $a = Company::factory()->create();
    $b = Company::factory()->create();
    enableNotices($a);
    enableNotices($b);
    $adminA = companyAdminFor($a);
    $adminB = companyAdminFor($b);
    $notice = favNotice();
    $memberB = memberFor($b, 'operator');

    $this->actingAs($adminA)->post(route('public-notices.favorite', $notice->uuid));

    $this->actingAs($adminB)->get(route('public-notices.favorites'))->assertDontSee($notice->object);
    $this->actingAs($adminB)->delete(route('public-notices.unfavorite', $notice->uuid));
    expect(PublicNoticeFavorite::query()->withoutGlobalScope('company')->count())->toBe(1);

    // Um usuário de B não pode colocar alguém de A na audiência.
    $userA = memberFor($a, 'operator');
    $this->actingAs($adminB)->post(route('public-notices.favorite', $notice->uuid), [
        'audience_set' => 1,
        'audience' => [$userA->id],
    ])->assertSessionHasErrors('audience.0');
    expect(PublicNoticeFavorite::query()->withoutGlobalScope('company')->first()->users()->count())->toBe(0);
});

it('returns 404 for an unknown notice and when the module is off', function () {
    $company = Company::factory()->create();
    $admin = companyAdminFor($company);
    $notice = favNotice();

    $this->actingAs($admin)->post(route('public-notices.favorite', $notice->uuid))->assertNotFound();

    enableNotices($company);
    $this->actingAs($admin)->post(route('public-notices.favorite', (string) Str::uuid()))->assertNotFound();
});

it('does not depend on the notice database to list favorites', function () {
    $company = Company::factory()->create();
    enableNotices($company);
    $admin = companyAdminFor($company);
    $notice = favNotice(['object' => 'Cadeira de rodas']);

    $this->actingAs($admin)->post(route('public-notices.favorite', $notice->uuid));
    $notice->delete();

    $this->actingAs($admin)->get(route('public-notices.favorites'))->assertOk()->assertDontSee('Cadeira de rodas');
});

it('shows how much time is left until the proposals close', function () {
    Carbon\Carbon::setTestNow('2027-01-01 12:00:00');
    $company = Company::factory()->create();
    enableNotices($company);
    $admin = companyAdminFor($company);
    favNotice(['object' => 'Prazo longo', 'proposals_close_at' => CarbonImmutable::now()->addDays(2)->addHours(3)]);
    favNotice(['object' => 'Prazo curto', 'proposals_close_at' => CarbonImmutable::now()->addHours(5)->addMinutes(20)]);

    $this->actingAs($admin)->get(route('public-notices.index'))
        ->assertSee('Faltam 2 dias e <strong>3 h</strong> para o fim das propostas', false)
        ->assertSee('Faltam <strong>5 h 20 min</strong> para o fim das propostas', false);

    Carbon\Carbon::setTestNow();
});

it('returns null for time left once the proposals are closed', function () {
    $notice = favNotice(['proposals_close_at' => CarbonImmutable::now()->subMinute()]);

    expect($notice->timeUntilClose(CarbonImmutable::now()))->toBeNull();
});

it('filters favorites by open or closed proposals', function () {
    Carbon\Carbon::setTestNow('2027-01-01 12:00:00');
    $company = Company::factory()->create();
    enableNotices($company);
    $admin = companyAdminFor($company);
    $open = favNotice(['object' => 'Edital aberto', 'proposals_close_at' => CarbonImmutable::now()->addDays(2)]);
    $closed = favNotice(['object' => 'Edital encerrado', 'proposals_close_at' => CarbonImmutable::now()->subDay()]);
    $this->actingAs($admin)->post(route('public-notices.favorite', $open->uuid));
    $this->actingAs($admin)->post(route('public-notices.favorite', $closed->uuid));

    $this->actingAs($admin)->get(route('public-notices.favorites', ['status' => 'open']))
        ->assertSee('Edital aberto')
        ->assertDontSee('Edital encerrado');
    $this->actingAs($admin)->get(route('public-notices.favorites', ['status' => 'closed']))
        ->assertSee('Edital encerrado')
        ->assertDontSee('Edital aberto');
    $this->actingAs($admin)->get(route('public-notices.favorites'))
        ->assertSee('Edital aberto')
        ->assertSee('Edital encerrado');

    Carbon\Carbon::setTestNow();
});

it('runs the favorites migration again without failing when its tables already exist', function () {
    $migration = require database_path('migrations/2027_01_01_100000_create_public_notice_favorites_table.php');

    $migration->up();

    expect(Schema::hasTable('public_notice_favorites'))->toBeTrue()
        ->and(Schema::hasTable('public_notice_favorite_users'))->toBeTrue();
});

it('checks every name of a company-wide favorite and keeps it company-wide when all are checked', function () {
    $company = Company::factory()->create();
    enableNotices($company);
    $admin = companyAdminFor($company);
    $member = memberFor($company, 'operator');
    $notice = favNotice(['object' => 'Painel de quem vê']);

    $this->actingAs($admin)->post(route('public-notices.favorite', $notice->uuid));
    $this->actingAs($admin)->get(route('public-notices.show', $notice->uuid))
        ->assertSee('value="'.$member->id.'" class="checkbox" checked', false);

    $this->actingAs($admin)->post(route('public-notices.favorite', $notice->uuid), [
        'audience_set' => 1,
        'audience' => [$admin->id, $member->id],
    ]);
    expect(PublicNoticeFavorite::query()->firstOrFail()->users()->count())->toBe(0);
});

it('makes the favorite company-wide through the shortcut', function () {
    $company = Company::factory()->create();
    enableNotices($company);
    $member = memberFor($company, 'operator');
    $notice = favNotice();

    $this->actingAs($member)->post(route('public-notices.favorite', $notice->uuid), ['scope' => 'all']);
    expect(PublicNoticeFavorite::query()->firstOrFail()->users()->count())->toBe(0);
});

it('answers with only the panel fragment, with the names checked, when saved without reloading', function () {
    $company = Company::factory()->create();
    enableNotices($company);
    $admin = companyAdminFor($company);
    $member = memberFor($company, 'operator');
    $notice = favNotice(['object' => 'Resposta parcial']);

    $response = $this->actingAs($admin)
        ->withHeaders(['X-Partial' => '1', 'Accept' => 'text/html'])
        ->post(route('public-notices.favorite', $notice->uuid), [
            'region' => 'panel',
            'audience_set' => 1,
            'audience' => [$member->id],
        ]);

    $response->assertOk()
        ->assertSee('data-favorite-region="panel"', false)
        ->assertSee('value="'.$member->id.'" class="checkbox" checked', false)
        ->assertDontSee('<html', false);
});

it('answers with only the heart fragment when the heart is toggled without reloading', function () {
    $company = Company::factory()->create();
    enableNotices($company);
    $admin = companyAdminFor($company);
    $notice = favNotice();

    $this->actingAs($admin)
        ->withHeaders(['X-Partial' => '1', 'Accept' => 'text/html'])
        ->post(route('public-notices.favorite', $notice->uuid), ['region' => 'heart'])
        ->assertOk()
        ->assertSee('aria-pressed="true"', false)
        ->assertSee('data-favorite-region="heart"', false)
        ->assertDontSee('<html', false);

    $this->actingAs($admin)
        ->withHeaders(['X-Partial' => '1', 'Accept' => 'text/html'])
        ->delete(route('public-notices.unfavorite', $notice->uuid), ['region' => 'heart'])
        ->assertOk()
        ->assertSee('aria-pressed="false"', false);
});

it('places the company favorites panel after the files section on the detail page', function () {
    $company = Company::factory()->create();
    enableNotices($company);
    $admin = companyAdminFor($company);
    $notice = favNotice(['object' => 'Ordem do detalhe']);

    $html = $this->actingAs($admin)->get(route('public-notices.show', $notice->uuid))->assertOk()->getContent();

    expect(strpos($html, 'id="pn-fav-panel-title"'))->toBeGreaterThan(strpos($html, 'id="pn-files-title"'));
});

it('removes the favorite when no name is checked, instead of making it company-wide', function () {
    $company = Company::factory()->create();
    enableNotices($company);
    $admin = companyAdminFor($company);
    $member = memberFor($company, 'operator');
    $notice = favNotice();

    $this->actingAs($admin)->withHeaders(['X-Partial' => '1'])->post(route('public-notices.favorite', $notice->uuid), [
        'region' => 'panel',
        'audience_set' => 1,
        'audience' => [$member->id],
    ]);
    $this->actingAs($admin)->withHeaders(['X-Partial' => '1'])->post(route('public-notices.favorite', $notice->uuid), [
        'region' => 'panel',
        'audience_set' => 1,
    ])->assertSee('data-favorite-region="panel"', false);

    expect(PublicNoticeFavorite::query()->withoutGlobalScope('company')->count())->toBe(0);
});

it('does not create a favorite when unchecking everyone on a notice that is not favorited', function () {
    $company = Company::factory()->create();
    enableNotices($company);
    $admin = companyAdminFor($company);
    $notice = favNotice();

    $this->actingAs($admin)->withHeaders(['X-Partial' => '1'])->post(route('public-notices.favorite', $notice->uuid), [
        'region' => 'panel',
        'audience_set' => 1,
    ]);

    expect(PublicNoticeFavorite::query()->withoutGlobalScope('company')->count())->toBe(0);
});

it('offers only "favorite for everyone" while the notice is not favorited', function () {
    $company = Company::factory()->create();
    enableNotices($company);
    $admin = companyAdminFor($company);
    $notice = favNotice(['object' => 'Sem favorito ainda']);

    $this->actingAs($admin)->get(route('public-notices.show', $notice->uuid))
        ->assertSee('name="scope" value="all"', false)
        ->assertDontSee('Desfavoritar para todos');
});

it('shows "remove for everyone" only when every name is checked, otherwise "favorite for everyone"', function () {
    $company = Company::factory()->create();
    enableNotices($company);
    $admin = companyAdminFor($company);
    $other = memberFor($company, 'operator');
    $notice = favNotice(['object' => 'Um botão só']);

    $this->actingAs($admin)->post(route('public-notices.favorite', $notice->uuid), ['audience_set' => 1, 'audience' => [$admin->id]]);
    $this->actingAs($admin)->get(route('public-notices.show', $notice->uuid))
        ->assertSee('name="scope" value="all"', false)
        ->assertDontSee('Desfavoritar para todos');

    $this->actingAs($admin)->post(route('public-notices.favorite', $notice->uuid), ['audience_set' => 1, 'audience' => [$admin->id, $other->id]]);
    $this->actingAs($admin)->get(route('public-notices.show', $notice->uuid))
        ->assertDontSee('name="scope" value="all"', false)
        ->assertSee('Desfavoritar para todos');
});

it('does not offer a save button in the company favorites panel', function () {
    $company = Company::factory()->create();
    enableNotices($company);
    $admin = companyAdminFor($company);
    $notice = favNotice(['object' => 'Sem botão salvar']);
    $this->actingAs($admin)->post(route('public-notices.favorite', $notice->uuid));

    $this->actingAs($admin)->withHeaders(['X-Partial' => '1'])
        ->post(route('public-notices.favorite', $notice->uuid), ['region' => 'panel', 'audience_set' => 1, 'audience' => [$admin->id]])
        ->assertOk()
        ->assertDontSee('Salvar quem vê')
        ->assertDontSee('<noscript', false);
});
