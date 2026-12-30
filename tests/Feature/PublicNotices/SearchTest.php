<?php

use App\Models\Company;
use App\Models\Pncp\PublicNotice;
use App\Models\Pncp\PublicNoticeItem;
use App\Services\Addons\ModuleActivation;
use App\Services\PublicNotices\PublicNoticeSearch;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;

/*
| Busca e detalhe de licitações abertas (ADR-0023, fase 1, prompt A08 6.2 e 6.3). Dados no banco "pncp" (SQLite nos testes).
*/

function noticeFor(array $attributes = [], array $items = []): PublicNotice
{
    $notice = PublicNotice::query()->create(array_merge([
        'uuid' => (string) Str::uuid(),
        'pncp_control_number' => (string) Str::uuid(),
        'org_cnpj' => '11111111000111',
        'org_name' => 'PREFEITURA EXEMPLO',
        'uf' => 'SP',
        'municipality' => 'Exemplópolis',
        'modality_code' => 6,
        'modality_name' => 'Pregão - Eletrônico',
        'year' => 2026,
        'sequence' => random_int(1, 999999),
        'object' => 'Aquisição de material de escritório',
        'estimated_value' => 1000,
        'proposals_close_at' => CarbonImmutable::now()->addDays(5),
        'is_valid' => true,
        'pncp_url' => 'https://pncp.gov.br/app/editais/11111111000111/2026/1',
        'items_collected_at' => now(),
        'files_collected_at' => now(),
    ], $attributes));

    foreach ($items as $number => $description) {
        PublicNoticeItem::query()->create([
            'public_notice_id' => $notice->id,
            'number' => $number + 1,
            'description' => $description,
        ]);
    }

    return $notice;
}

function searchFor(array $filters = []): array
{
    $ids = app(PublicNoticeSearch::class)
        ->search($filters, CarbonImmutable::now(), 'America/Sao_Paulo')
        ->pluck('id')
        ->all();

    return $ids;
}

beforeEach(function () {
    Carbon\Carbon::setTestNow('2026-12-28 12:00:00');
    Artisan::call('migrate:fresh', [
        '--database' => 'pncp',
        '--path' => 'database/migrations/pncp',
        '--force' => true,
    ]);
});

afterEach(fn () => Carbon\Carbon::setTestNow());

it('finds a tender when the term only appears in the description of one item', function () {
    $hit = noticeFor(['object' => 'Aquisição de equipamentos'], ['Cadeira de rodas dobrável', 'Mesa de escritório']);
    noticeFor(['object' => 'Aquisição de equipamentos'], ['Mesa', 'Cadeira de escritório']);

    expect(searchFor(['q' => 'cadeira de rodas']))->toBe([$hit->id]);
});

it('finds a tender when every word is in the object', function () {
    $hit = noticeFor(['object' => 'Compra de cadeira de rodas para o hospital']);

    expect(searchFor(['q' => 'Cadeira RODAS']))->toBe([$hit->id]);
});

it('does not match when the words are split across different items', function () {
    noticeFor(['object' => 'Compra diversa'], ['Cadeira de escritório', 'Rodas de borracha']);

    expect(searchFor(['q' => 'cadeira rodas']))->toBe([]);
});

it('applies the value rule: unknown values are out unless asked for', function () {
    $known = noticeFor(['estimated_value' => 500]);
    $unknown = noticeFor(['estimated_value' => null]);

    expect(searchFor(['min_value' => 100]))->toBe([$known->id])
        ->and(searchFor(['min_value' => 100, 'include_unknown' => true]))->toBe([$known->id, $unknown->id])
        ->and(searchFor([]))->toContain($unknown->id);
});

it('only shows open proposals with a valid situation, closest first', function () {
    $later = noticeFor(['proposals_close_at' => CarbonImmutable::now()->addDays(9)]);
    $sooner = noticeFor(['proposals_close_at' => CarbonImmutable::now()->addDays(2)]);
    noticeFor(['proposals_close_at' => CarbonImmutable::now()->subDay()]);
    noticeFor(['is_valid' => false]);

    expect(searchFor([]))->toBe([$sooner->id, $later->id]);
});

it('combines words, UF, modality and dates', function () {
    $hit = noticeFor(['uf' => 'MG', 'modality_code' => 8, 'modality_name' => 'Dispensa', 'object' => 'Papel A4']);
    noticeFor(['uf' => 'MG', 'modality_code' => 6, 'object' => 'Papel A4']);
    noticeFor(['uf' => 'SP', 'modality_code' => 8, 'object' => 'Papel A4']);

    expect(searchFor(['q' => 'papel', 'uf' => ['MG'], 'modality' => [8]]))->toBe([$hit->id]);
});

it('uses 404 when the module is off for the company, and 200 when it is on', function () {
    $company = Company::factory()->create();
    $user = companyAdminFor($company);
    noticeFor();

    $this->actingAs($user)->get(route('public-notices.index'))->assertNotFound();

    app(ModuleActivation::class)->set($company, 'public_notices', true, platformAdmin());

    $this->actingAs($user)->get(route('public-notices.index'))->assertOk();
});

it('keeps each company isolated: activating A does not open B', function () {
    $a = Company::factory()->create();
    $b = Company::factory()->create();
    app(ModuleActivation::class)->set($a, 'public_notices', true, platformAdmin());

    $this->actingAs(companyAdminFor($a))->get(route('public-notices.index'))->assertOk();
    $this->actingAs(companyAdminFor($b))->get(route('public-notices.index'))->assertNotFound();
});

it('shows the detail to an active company and 404 for an unknown notice', function () {
    $a = Company::factory()->create();
    app(ModuleActivation::class)->set($a, 'public_notices', true, platformAdmin());
    $notice = noticeFor(['object' => 'Objeto de teste'], ['Item A']);

    $this->actingAs(companyAdminFor($a))->get(route('public-notices.show', $notice->uuid))
        ->assertOk()
        ->assertSee('Objeto de teste')
        ->assertSee('Item A');

    $this->actingAs(companyAdminFor($a))->get(route('public-notices.show', (string) Str::uuid()))->assertNotFound();
});

it('renders the collapsible filter panel on the open tenders page', function () {
    $a = Company::factory()->create();
    app(ModuleActivation::class)->set($a, 'public_notices', true, platformAdmin());

    $html = $this->actingAs(companyAdminFor($a))->get(route('public-notices.index'))->assertOk()->getContent();

    expect($html)
        ->toContain('filter-panel')
        ->toContain('x-data="filterBar"')
        ->toContain('class="filter-toggle"')
        ->and(substr_count($html, 'data-filter-group="closes"'))->toBe(2);
});

it('filters the open tenders by items already fetched (EHDA) or not yet fetched (PNCP)', function () {
    $fetched = noticeFor(['items_collected_at' => now()]);
    $pending = noticeFor(['items_collected_at' => null]);

    expect(searchFor(['origin' => ['ehda']]))->toBe([$fetched->id])
        ->and(searchFor(['origin' => ['pncp']]))->toBe([$pending->id])
        ->and(searchFor(['origin' => ['pncp', 'ehda']]))->toHaveCount(2)
        ->and(searchFor([]))->toHaveCount(2);
});

it('shows the origin checkboxes in the filter panel and narrows the list from the form', function () {
    $company = Company::factory()->create();
    app(ModuleActivation::class)->set($company, 'public_notices', true, platformAdmin());
    noticeFor(['object' => 'Item já buscado', 'items_collected_at' => now()]);
    noticeFor(['object' => 'Item ainda não buscado', 'items_collected_at' => null]);

    $this->actingAs(companyAdminFor($company))
        ->get(route('public-notices.index', ['origin' => ['ehda']]))
        ->assertOk()
        ->assertSee('name="origin[]" value="pncp"', false)
        ->assertSee('name="origin[]" value="ehda" class="checkbox" checked', false)
        ->assertSee('Item já buscado')
        ->assertDontSee('Item ainda não buscado');
});
