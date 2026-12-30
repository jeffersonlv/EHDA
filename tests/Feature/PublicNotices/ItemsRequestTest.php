<?php

use App\Models\Company;
use App\Models\Pncp\PublicNotice;
use App\Services\Addons\ModuleActivation;
use App\Services\Pncp\PncpSpaceGuard;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/*
| Buscar itens de uma licitação do PNCP sem recarregar (ADR-0023, D10): o clique só enfileira para o coletor.
*/

beforeEach(function () {
    Artisan::call('migrate:fresh', [
        '--database' => 'pncp',
        '--path' => 'database/migrations/pncp',
        '--force' => true,
    ]);

    // Sem a API de verdade: por padrão o PNCP responde erro, então o clique só enfileira (testes antigos).
    Http::fake(fn () => Http::response('erro', 500));
});

function pendingItemsNotice(array $attributes = []): PublicNotice
{
    return PublicNotice::query()->create(array_merge([
        'uuid' => (string) Str::uuid(),
        'pncp_control_number' => (string) Str::uuid(),
        'org_cnpj' => '11111111000111',
        'org_name' => 'PREFEITURA EXEMPLO',
        'uf' => 'SP',
        'modality_code' => 4,
        'modality_name' => 'Concorrência - Eletrônica',
        'year' => 2026,
        'sequence' => random_int(1, 999999),
        'object' => 'Obra de reconstrução de comportas',
        'estimated_value' => 638697.42,
        'proposals_close_at' => CarbonImmutable::now()->addDays(5),
        'is_valid' => true,
        'pncp_url' => 'https://pncp.gov.br/app/editais/11111111000111/2026/1',
    ], $attributes));
}

it('queues the items for the collector and returns the section without reloading', function () {
    $company = Company::factory()->create();
    app(ModuleActivation::class)->set($company, 'public_notices', true, platformAdmin());
    $notice = pendingItemsNotice();

    $response = $this->actingAs(companyAdminFor($company))
        ->withHeaders(['X-Partial' => '1', 'Accept' => 'text/html'])
        ->post(route('public-notices.items.request', $notice->uuid));

    $response->assertOk()
        ->assertSee('data-pn-items-poll', false)
        ->assertSee('Buscando os itens no PNCP', false)
        ->assertDontSee('data-pn-items-request', false);

    expect($notice->refresh()->items_for_update_at)->not->toBeNull()
        ->and($notice->itemsQueued())->toBeTrue();
});

it('falls back to a redirect to the notice without JavaScript', function () {
    $company = Company::factory()->create();
    app(ModuleActivation::class)->set($company, 'public_notices', true, platformAdmin());
    $notice = pendingItemsNotice();

    $this->actingAs(companyAdminFor($company))
        ->post(route('public-notices.items.request', $notice->uuid))
        ->assertRedirect(route('public-notices.show', $notice->uuid));

    expect($notice->refresh()->itemsQueued())->toBeTrue();
});

it('shows the button again only while the items are missing', function () {
    $company = Company::factory()->create();
    app(ModuleActivation::class)->set($company, 'public_notices', true, platformAdmin());
    $notice = pendingItemsNotice();
    $admin = companyAdminFor($company);

    $this->actingAs($admin)
        ->get(route('public-notices.show', $notice->uuid))
        ->assertOk()
        ->assertSee('data-pn-items-request', false)
        ->assertSee('Buscar itens agora');
});

it('does not touch the queue when the items were already collected', function () {
    $company = Company::factory()->create();
    app(ModuleActivation::class)->set($company, 'public_notices', true, platformAdmin());
    $collectedAt = CarbonImmutable::parse('2026-12-29 10:00:00');
    $notice = pendingItemsNotice(['items_collected_at' => $collectedAt, 'items_for_update_at' => null]);

    $this->actingAs(companyAdminFor($company))
        ->withHeaders(['X-Partial' => '1'])
        ->post(route('public-notices.items.request', $notice->uuid))
        ->assertOk()
        ->assertDontSee('data-pn-items-poll', false);

    expect($notice->refresh()->items_for_update_at)->toBeNull();
});

it('returns 404 to a company without the module, and the queue set by an active company serves both', function () {
    $active = Company::factory()->create();
    $inactive = Company::factory()->create();
    app(ModuleActivation::class)->set($active, 'public_notices', true, platformAdmin());
    $notice = pendingItemsNotice();

    $this->actingAs(companyAdminFor($inactive))
        ->post(route('public-notices.items.request', $notice->uuid))
        ->assertNotFound();

    $this->actingAs(companyAdminFor($inactive))
        ->get(route('public-notices.items', $notice->uuid))
        ->assertNotFound();

    $this->actingAs(companyAdminFor($active))
        ->withHeaders(['X-Partial' => '1'])
        ->post(route('public-notices.items.request', $notice->uuid))
        ->assertOk();

    $this->actingAs(companyAdminFor($active))
        ->get(route('public-notices.items', $notice->uuid))
        ->assertOk()
        ->assertSee('data-pn-items-poll', false);
});

it('does not queue items of a closed notice and says why', function () {
    $company = Company::factory()->create();
    app(ModuleActivation::class)->set($company, 'public_notices', true, platformAdmin());
    $notice = pendingItemsNotice(['proposals_close_at' => CarbonImmutable::now()->subDay()]);
    $admin = companyAdminFor($company);

    $this->actingAs($admin)
        ->withHeaders(['X-Partial' => '1'])
        ->post(route('public-notices.items.request', $notice->uuid))
        ->assertOk()
        ->assertSee('já encerraram', false)
        ->assertDontSee('data-pn-items-request', false)
        ->assertDontSee('data-pn-items-poll', false);

    expect($notice->refresh()->items_for_update_at)->toBeNull();
});

it('explains a stopped collection instead of queuing forever', function () {
    $company = Company::factory()->create();
    app(ModuleActivation::class)->set($company, 'public_notices', true, platformAdmin());
    $notice = pendingItemsNotice(['items_for_update_at' => now()]);
    $this->mock(PncpSpaceGuard::class, fn ($m) => $m->shouldReceive('stopsCollection')->andReturn(true));

    $this->actingAs(companyAdminFor($company))
        ->get(route('public-notices.show', $notice->uuid))
        ->assertOk()
        ->assertSee('limite de espaço', false)
        ->assertDontSee('data-pn-items-poll', false)
        ->assertDontSee('data-pn-items-refresh', false);
});

it('keeps a refresh button while the items are queued', function () {
    $company = Company::factory()->create();
    app(ModuleActivation::class)->set($company, 'public_notices', true, platformAdmin());
    $notice = pendingItemsNotice(['items_for_update_at' => now()]);

    $this->actingAs(companyAdminFor($company))
        ->get(route('public-notices.items', $notice->uuid))
        ->assertOk()
        ->assertSee('data-pn-items-refresh', false)
        ->assertSee('data-pn-items-poll', false);
});

it('a new request clears the wait of a failed try', function () {
    $company = Company::factory()->create();
    app(ModuleActivation::class)->set($company, 'public_notices', true, platformAdmin());
    $notice = pendingItemsNotice(['items_attempts' => 3, 'items_retry_at' => CarbonImmutable::now()->addHour()]);

    $this->actingAs(companyAdminFor($company))
        ->withHeaders(['X-Partial' => '1'])
        ->post(route('public-notices.items.request', $notice->uuid))
        ->assertOk();

    $notice->refresh();

    expect($notice->items_retry_at)->toBeNull()
        ->and($notice->items_attempts)->toBe(0)
        ->and($notice->itemsQueued())->toBeTrue();
});

it('a click collects the items at once when the API answers (ADR-0024)', function () {
    $company = Company::factory()->create();
    app(ModuleActivation::class)->set($company, 'public_notices', true, platformAdmin());
    $notice = pendingItemsNotice(['org_cnpj' => '11111111000111', 'year' => 2026, 'sequence' => 1]);
    Http::swap(new Factory);
    Http::fake(fn () => Http::response([
        ['numeroItem' => 1, 'descricao' => 'Papel A4', 'quantidade' => 10, 'unidadeMedida' => 'RESMA', 'valorUnitarioEstimado' => 20],
    ]));

    $this->actingAs(companyAdminFor($company))
        ->withHeaders(['X-Partial' => '1'])
        ->post(route('public-notices.items.request', $notice->uuid))
        ->assertOk()
        ->assertSee('Papel A4', false);

    $notice->refresh();

    expect($notice->items_collected_at)->not->toBeNull()
        ->and($notice->itemsQueued())->toBeFalse()
        ->and($notice->items()->count())->toBe(1);
});

it('a click that gets no answer leaves the tender queued for the cron', function () {
    $company = Company::factory()->create();
    app(ModuleActivation::class)->set($company, 'public_notices', true, platformAdmin());
    $notice = pendingItemsNotice(['org_cnpj' => '11111111000111', 'year' => 2026, 'sequence' => 1]);

    $this->actingAs(companyAdminFor($company))
        ->withHeaders(['X-Partial' => '1'])
        ->post(route('public-notices.items.request', $notice->uuid))
        ->assertOk();

    $notice->refresh();

    expect($notice->items_collected_at)->toBeNull()
        ->and($notice->itemsQueued())->toBeTrue()
        ->and($notice->items_retry_at)->toBeNull();
});

it('a click while the items job is running only queues the tender', function () {
    $company = Company::factory()->create();
    app(ModuleActivation::class)->set($company, 'public_notices', true, platformAdmin());
    $notice = pendingItemsNotice(['org_cnpj' => '11111111000111', 'year' => 2026, 'sequence' => 1]);
    Http::fake(fn () => Http::response([
        ['numeroItem' => 1, 'descricao' => 'Papel A4', 'quantidade' => 10, 'unidadeMedida' => 'RESMA', 'valorUnitarioEstimado' => 20],
    ]));
    DB::connection('pncp')->table('pncp_sync_locks')->insert([
        'name' => 'items',
        'token' => 'outra-execucao',
        'expires_at' => now()->addMinute(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs(companyAdminFor($company))
        ->withHeaders(['X-Partial' => '1'])
        ->post(route('public-notices.items.request', $notice->uuid))
        ->assertOk();

    $notice->refresh();

    expect($notice->items_collected_at)->toBeNull()
        ->and($notice->itemsQueued())->toBeTrue()
        ->and($notice->items()->count())->toBe(0);
});

it('keeps the search filters when going back from a notice without items', function () {
    $company = Company::factory()->create();
    app(ModuleActivation::class)->set($company, 'public_notices', true, platformAdmin());
    $notice = pendingItemsNotice();
    $filters = ['q' => 'comporta', 'uf' => ['SP'], 'min_value' => '1000'];

    $this->actingAs(companyAdminFor($company))
        ->get(route('public-notices.index', $filters))
        ->assertOk()
        ->assertSee(e(route('public-notices.show', ['notice' => $notice->uuid] + $filters)), false);

    $this->actingAs(companyAdminFor($company))
        ->get(route('public-notices.show', ['notice' => $notice->uuid] + $filters))
        ->assertOk()
        ->assertSee('href="'.e(route('public-notices.index', $filters)).'"', false)
        ->assertSee('action="'.e(route('public-notices.items.request', ['notice' => $notice->uuid] + $filters)).'"', false);
});

it('redirects back to the notice with the filters when the items are requested without JavaScript', function () {
    $company = Company::factory()->create();
    app(ModuleActivation::class)->set($company, 'public_notices', true, platformAdmin());
    $notice = pendingItemsNotice();

    $this->actingAs(companyAdminFor($company))
        ->post(route('public-notices.items.request', ['notice' => $notice->uuid, 'q' => 'comporta']))
        ->assertRedirect(route('public-notices.show', ['notice' => $notice->uuid, 'q' => 'comporta']));
});

it('shows a loader and an elapsed counter while the items are queued', function () {
    $company = Company::factory()->create();
    app(ModuleActivation::class)->set($company, 'public_notices', true, platformAdmin());
    $notice = pendingItemsNotice(['items_for_update_at' => now()->subMinutes(3)]);

    $this->actingAs(companyAdminFor($company))
        ->get(route('public-notices.items', $notice->uuid))
        ->assertOk()
        ->assertSee('data-pn-items-loading', false)
        ->assertSee('animate-spin', false)
        ->assertSee('data-pn-items-elapsed', false)
        ->assertSee('data-since="'.$notice->items_for_update_at->toIso8601String().'"', false)
        ->assertSee('Buscando os itens no PNCP', false)
        ->assertDontSee('Os itens ainda não foram coletados', false);
});
