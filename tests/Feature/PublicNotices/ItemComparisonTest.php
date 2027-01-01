<?php

use App\Models\Company;
use App\Models\Pncp\PublicNotice;
use App\Models\Pncp\PublicNoticeItem;
use App\Services\Addons\ModuleActivation;
use App\Services\Pncp\PncpRecordMapper;
use App\Services\Pncp\PncpSyncRunner;
use App\Services\PublicNotices\PublicNoticeItemComparison;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/*
| Comparação dos itens guardados com os itens lidos agora do PNCP (sem gravar nada).
*/

function storedItem(int $number, string $description, string $quantity, string $unit, ?string $price = null): PublicNoticeItem
{
    return new PublicNoticeItem(['number' => $number, 'description' => $description, 'quantity' => $quantity, 'unit' => $unit, 'estimated_unit_price' => $price]);
}

function liveItem(int $number, string $description, ?float $quantity, string $unit, ?float $price = null): array
{
    return ['number' => $number, 'description' => $description, 'quantity' => $quantity, 'unit' => $unit, 'estimated_unit_price' => $price];
}

it('says up to date when the stored items match the PNCP', function () {
    $stored = collect([storedItem(1, 'Papel A4', '10.000', 'RESMA', '25.5000')]);

    $result = app(PublicNoticeItemComparison::class)->compare($stored, [liveItem(1, 'Papel A4', 10.0, 'RESMA', 25.5)]);

    expect($result['upToDate'])->toBeTrue()
        ->and($result['added'])->toBe([])
        ->and($result['removed'])->toBe([])
        ->and($result['changed'])->toBe([]);
});

it('ignores spaces around the text and the way decimals are written', function () {
    $stored = collect([storedItem(1, 'Papel A4 ', '5.000', 'CX', null)]);

    $result = app(PublicNoticeItemComparison::class)->compare($stored, [liveItem(1, 'Papel A4', 5.0, 'CX', null)]);

    expect($result['upToDate'])->toBeTrue();
});

it('lists the items that were added, removed or changed on the PNCP', function () {
    $stored = collect([
        storedItem(1, 'Papel A4', '10.000', 'RESMA', '25.5000'),
        storedItem(2, 'Caneta', '5.000', 'CX', null),
    ]);
    $live = [
        liveItem(1, 'Papel A4', 12.0, 'RESMA', 26.0),
        liveItem(3, 'Grampeador', 2.0, 'UN', 40.0),
    ];

    $result = app(PublicNoticeItemComparison::class)->compare($stored, $live);

    expect($result['upToDate'])->toBeFalse()
        ->and(array_column($result['added'], 'number'))->toBe([3])
        ->and(array_column($result['removed'], 'number'))->toBe([2])
        ->and($result['changed'])->toHaveCount(1)
        ->and($result['changed'][0]['number'])->toBe(1)
        ->and($result['changed'][0]['fields'])->toBe(['quantity', 'estimated_unit_price']);
});

it('treats a reference price that appears on the PNCP as a change', function () {
    $stored = collect([storedItem(1, 'Papel A4', '10.000', 'RESMA', null)]);

    $result = app(PublicNoticeItemComparison::class)->compare($stored, [liveItem(1, 'Papel A4', 10.0, 'RESMA', 25.0)]);

    expect($result['upToDate'])->toBeFalse()
        ->and($result['changed'][0]['fields'])->toBe(['estimated_unit_price']);
});

beforeEach(function () {
    Artisan::call('migrate:fresh', [
        '--database' => 'pncp',
        '--path' => 'database/migrations/pncp',
        '--force' => true,
    ]);
});

function comparableNotice(int $sequence = 1): PublicNotice
{
    $notice = PublicNotice::query()->create([
        'uuid' => (string) Str::uuid(),
        'pncp_control_number' => "11111111000111-1-00000{$sequence}/2026",
        'org_cnpj' => '11111111000111',
        'org_name' => 'PREFEITURA EXEMPLO',
        'uf' => 'SP',
        'modality_code' => 6,
        'modality_name' => 'Pregão - Eletrônico',
        'year' => 2026,
        'sequence' => $sequence,
        'number' => '045/2026',
        'object' => 'Aquisição de material de limpeza',
        'proposals_close_at' => CarbonImmutable::parse('2027-01-10 12:00:00', 'UTC'),
        'items_collected_at' => now(),
    ]);
    PublicNoticeItem::query()->create(['public_notice_id' => $notice->id, 'number' => 1, 'description' => 'Papel A4', 'quantity' => 10, 'unit' => 'RESMA', 'estimated_unit_price' => 25.5]);

    return $notice;
}

/** Campos do edital como o PncpRecordMapper devolve, iguais aos de comparableNotice() salvo o que for passado. */
function liveNoticeOf(array $changes = []): array
{
    return array_merge([
        'object' => 'Aquisição de material de limpeza',
        'org_name' => 'PREFEITURA EXEMPLO',
        'unit_code' => null,
        'unit_name' => null,
        'uf' => 'SP',
        'municipality' => null,
        'modality_name' => 'Pregão - Eletrônico',
        'dispute_mode_name' => null,
        'number' => '045/2026',
        'estimated_value' => null,
        'proposals_open_at' => null,
        'proposals_close_at' => CarbonImmutable::parse('2027-01-10 12:00:00', 'UTC'),
        'situation' => null,
        'source_system' => null,
        'source_url' => null,
    ], $changes);
}

/** Registro da consulta de uma compra no PNCP (mesmos nomes de campo da lista). */
function liveCompra(int $sequence = 1, array $changes = []): array
{
    return array_merge([
        'numeroControlePNCP' => "11111111000111-1-00000{$sequence}/2026",
        'orgaoEntidade' => ['cnpj' => '11111111000111', 'razaoSocial' => 'PREFEITURA EXEMPLO', 'esferaId' => 'M', 'poderId' => 'E'],
        'unidadeOrgao' => ['codigoUnidade' => '123456', 'nomeUnidade' => 'Secretaria', 'ufSigla' => 'SP', 'municipioNome' => 'Exemplo'],
        'modalidadeId' => 6,
        'modalidadeNome' => 'Pregão - Eletrônico',
        'modoDisputaId' => 1,
        'modoDisputaNome' => 'Aberto',
        'numeroCompra' => '045/2026',
        'anoCompra' => 2026,
        'sequencialCompra' => $sequence,
        'objetoCompra' => 'Aquisição de material de limpeza',
        'valorTotalEstimado' => 1500000.0,
        'dataAberturaProposta' => '2027-01-03T09:00:00',
        'dataEncerramentoProposta' => '2027-01-10T12:00:00',
        'situacaoCompraNome' => 'Divulgada',
        'sistemaOrigem' => 'Sistema X',
        'linkSistemaOrigem' => 'https://sistema.example.gov.br/x',
        'dataAtualizacao' => '2026-12-30T10:00:00',
    ], $changes);
}

it('shows the item changes against the PNCP on the compare page for an active company', function () {
    $company = Company::factory()->create();
    app(ModuleActivation::class)->set($company, 'public_notices', true, platformAdmin());
    $notice = comparableNotice();
    $this->mock(PncpSyncRunner::class, fn ($m) => $m->shouldReceive('liveSnapshot')->once()->andReturn([
        'notice' => liveNoticeOf(),
        'items' => [['number' => 1, 'description' => 'Papel A4', 'quantity' => 12.0, 'unit' => 'RESMA', 'estimated_unit_price' => 26.0]],
    ]));

    $this->actingAs(companyAdminFor($company))
        ->get(route('public-notices.items.compare', $notice->uuid))
        ->assertOk()
        ->assertSee('Alterados no PNCP')
        ->assertSee('Atualizar itens');
});

it('says the source system is not informed when the PNCP has none', function () {
    $company = Company::factory()->create();
    app(ModuleActivation::class)->set($company, 'public_notices', true, platformAdmin());
    $notice = comparableNotice();
    $notice->forceFill(['source_system' => 'Sistema X'])->save();
    $this->mock(PncpSyncRunner::class, fn ($m) => $m->shouldReceive('liveSnapshot')->andReturn([
        'notice' => liveNoticeOf(['source_system' => null]),
        'items' => [['number' => 1, 'description' => 'Papel A4', 'quantity' => 10.0, 'unit' => 'RESMA', 'estimated_unit_price' => 25.5]],
    ]));

    $this->actingAs(companyAdminFor($company))
        ->get(route('public-notices.items.compare', $notice->uuid))
        ->assertOk()
        ->assertSee('O sistema de origem não foi informado pelo PNCP')
        ->assertSee('Sistema X');
});

it('shows a change in the edital data even when the items are the same', function () {
    $company = Company::factory()->create();
    app(ModuleActivation::class)->set($company, 'public_notices', true, platformAdmin());
    $notice = comparableNotice();
    $this->mock(PncpSyncRunner::class, fn ($m) => $m->shouldReceive('liveSnapshot')->andReturn([
        'notice' => liveNoticeOf(['object' => 'Aquisição de material de higiene', 'estimated_value' => 1500000.0]),
        'items' => [['number' => 1, 'description' => 'Papel A4', 'quantity' => 10.0, 'unit' => 'RESMA', 'estimated_unit_price' => 25.5]],
    ]));

    $this->actingAs(companyAdminFor($company))
        ->get(route('public-notices.items.compare', $notice->uuid))
        ->assertOk()
        ->assertSee('Dados da licitação')
        ->assertSee('Aquisição de material de higiene')
        ->assertSee('R$ 1.500.000,00')
        ->assertDontSee('Alterados no PNCP')
        ->assertSee('Atualizar itens');
});

it('says the edital and the items are the same when the PNCP matches the saved ones', function () {
    $company = Company::factory()->create();
    app(ModuleActivation::class)->set($company, 'public_notices', true, platformAdmin());
    $notice = comparableNotice();
    $this->mock(PncpSyncRunner::class, fn ($m) => $m->shouldReceive('liveSnapshot')->andReturn([
        'notice' => liveNoticeOf(),
        'items' => [['number' => 1, 'description' => 'Papel A4', 'quantity' => 10.0, 'unit' => 'RESMA', 'estimated_unit_price' => 25.5]],
    ]));

    $this->actingAs(companyAdminFor($company))
        ->get(route('public-notices.items.compare', $notice->uuid))
        ->assertOk()
        ->assertSee('A licitação e os itens estão iguais aos do PNCP.')
        ->assertDontSee('Atualizar itens');
});

it('shows an error and no update when the PNCP does not answer', function () {
    $company = Company::factory()->create();
    app(ModuleActivation::class)->set($company, 'public_notices', true, platformAdmin());
    $notice = comparableNotice();
    $this->mock(PncpSyncRunner::class, fn ($m) => $m->shouldReceive('liveSnapshot')->andReturn(null));

    $this->actingAs(companyAdminFor($company))
        ->get(route('public-notices.items.compare', $notice->uuid))
        ->assertOk()
        ->assertSee('Não foi possível consultar o PNCP agora.')
        ->assertDontSee('Atualizar itens');
});

it('updates the saved edital and items from the PNCP when the user asks', function () {
    $company = Company::factory()->create();
    app(ModuleActivation::class)->set($company, 'public_notices', true, platformAdmin());
    $notice = comparableNotice();
    $this->mock(PncpSyncRunner::class, fn ($m) => $m->shouldReceive('refreshNow')->once()->andReturn('collected'));

    $this->actingAs(companyAdminFor($company))
        ->post(route('public-notices.items.update', $notice->uuid))
        ->assertRedirect(route('public-notices.items.compare', $notice->uuid));
});

it('keeps the compare page closed for a company without the module (404)', function () {
    $company = Company::factory()->create();
    $notice = comparableNotice();

    $this->actingAs(companyAdminFor($company))
        ->get(route('public-notices.items.compare', $notice->uuid))
        ->assertNotFound();
});

it('offers the compare button on the notice screen, not on the item choice screen', function () {
    $company = Company::factory()->create();
    app(ModuleActivation::class)->set($company, 'public_notices', true, platformAdmin());
    $notice = comparableNotice();
    $compareUrl = route('public-notices.items.compare', $notice->uuid);

    $this->actingAs(companyAdminFor($company))
        ->get(route('public-notices.show', $notice->uuid))
        ->assertOk()
        ->assertSee($compareUrl);

    $this->actingAs(companyAdminFor($company))
        ->get(route('tenders.create', ['from_pncp' => $notice->uuid]))
        ->assertOk()
        ->assertDontSee($compareUrl);
});

it('does not wait between PNCP calls when the user asks for the comparison', function () {
    config(['pncp.http.min_interval_seconds' => 5]);
    $notice = comparableNotice();
    Http::swap(new Factory);
    Http::fake(function (Request $request) {
        if (str_contains($request->url(), '/consulta/v1/orgaos/')) {
            return Http::response(liveCompra(1));
        }

        return Http::response([['numeroItem' => 1, 'descricao' => 'Papel A4', 'quantidade' => 12, 'unidadeMedida' => 'RESMA', 'valorUnitarioEstimado' => 26]]);
    });

    $started = microtime(true);
    $live = app(PncpSyncRunner::class)->liveSnapshot($notice->fresh(), CarbonImmutable::now()->addSeconds(25));

    expect($live)->not->toBeNull()
        ->and(microtime(true) - $started)->toBeLessThan(3.0);
});

it('reads the edital and the items from the PNCP without saving anything', function () {
    config(['pncp.http.min_interval_seconds' => 0]);
    $notice = comparableNotice();
    Http::swap(new Factory);
    Http::fake(function (Request $request) {
        if (str_contains($request->url(), '/consulta/v1/orgaos/')) {
            return Http::response(liveCompra(1, ['objetoCompra' => 'Objeto novo']));
        }

        return Http::response([['numeroItem' => 1, 'descricao' => 'Papel A4', 'quantidade' => 12, 'unidadeMedida' => 'RESMA', 'valorUnitarioEstimado' => 26]]);
    });

    $live = app(PncpSyncRunner::class)->liveSnapshot($notice->fresh(), CarbonImmutable::now()->addSeconds(25));

    expect($live['notice']['object'])->toBe('Objeto novo')
        ->and($live['items'][0]['quantity'])->toBe(12.0)
        ->and($notice->fresh()->object)->toBe('Aquisição de material de limpeza')
        ->and($notice->fresh()->items->first()->quantity)->toEqual(10);
});

it('saves the edital and the items from the PNCP when refreshed', function () {
    config(['pncp.http.min_interval_seconds' => 0]);
    $notice = comparableNotice();
    Http::swap(new Factory);
    Http::fake(function (Request $request) {
        if (str_contains($request->url(), '/consulta/v1/orgaos/')) {
            return Http::response(liveCompra(1, ['objetoCompra' => 'Objeto novo', 'valorTotalEstimado' => 2000.0]));
        }

        return Http::response([['numeroItem' => 1, 'descricao' => 'Papel A4', 'quantidade' => 12, 'unidadeMedida' => 'RESMA', 'valorUnitarioEstimado' => 26]]);
    });

    expect(app(PncpSyncRunner::class)->refreshNow($notice->fresh()))->toBe('collected');

    $fresh = $notice->fresh();
    expect($fresh->object)->toBe('Objeto novo')
        ->and((float) $fresh->estimated_value)->toBe(2000.0)
        ->and($fresh->items)->toHaveCount(1)
        ->and((float) $fresh->items->first()->quantity)->toBe(12.0);
});

it('shows the PNCP complementary information with the edital data', function () {
    $company = Company::factory()->create();
    app(ModuleActivation::class)->set($company, 'public_notices', true, platformAdmin());
    $notice = comparableNotice();
    $notice->forceFill(['additional_information' => 'Entrega em 30 dias. Amostra obrigatória.'])->save();

    $this->actingAs(companyAdminFor($company))
        ->get(route('public-notices.show', $notice->uuid))
        ->assertOk()
        ->assertSee('Informação complementar')
        ->assertSee('Entrega em 30 dias. Amostra obrigatória.', false);
});

it('reads the complementary information from the PNCP record', function () {
    $fields = app(PncpRecordMapper::class)->fields(liveCompra(1, ['informacaoComplementar' => '  Prazo de entrega: 30 dias.  ']));

    expect($fields['additional_information'])->toBe('Prazo de entrega: 30 dias.');
});
