<?php

use App\Models\Company;
use App\Models\Pncp\PublicNotice;
use App\Models\Pncp\PublicNoticeItem;
use App\Services\Addons\ModuleActivation;
use App\Services\Pncp\PncpSyncRunner;
use App\Services\PublicNotices\PublicNoticeItemComparison;
use Illuminate\Support\Facades\Artisan;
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

function comparableNotice(): PublicNotice
{
    $notice = PublicNotice::query()->create([
        'uuid' => (string) Str::uuid(),
        'pncp_control_number' => (string) Str::uuid(),
        'org_cnpj' => '11111111000111',
        'org_name' => 'PREFEITURA EXEMPLO',
        'uf' => 'SP',
        'modality_code' => 6,
        'modality_name' => 'Pregão - Eletrônico',
        'year' => 2026,
        'sequence' => random_int(1, 999999),
        'number' => '045/2026',
        'object' => 'Aquisição de material de limpeza',
        'proposals_close_at' => now()->addDays(5),
        'items_collected_at' => now(),
    ]);
    PublicNoticeItem::query()->create(['public_notice_id' => $notice->id, 'number' => 1, 'description' => 'Papel A4', 'quantity' => 10, 'unit' => 'RESMA', 'estimated_unit_price' => 25.5]);

    return $notice;
}

it('shows the changes against the PNCP on the compare page for an active company', function () {
    $company = Company::factory()->create();
    app(ModuleActivation::class)->set($company, 'public_notices', true, platformAdmin());
    $notice = comparableNotice();
    $this->mock(PncpSyncRunner::class, fn ($m) => $m->shouldReceive('liveItems')->once()->andReturn([
        ['number' => 1, 'description' => 'Papel A4', 'quantity' => 12.0, 'unit' => 'RESMA', 'estimated_unit_price' => 26.0],
    ]));

    $this->actingAs(companyAdminFor($company))
        ->get(route('public-notices.items.compare', $notice->uuid))
        ->assertOk()
        ->assertSee('Alterados no PNCP')
        ->assertSee('Atualizar itens');
});

it('says the items are the same when the PNCP matches the saved ones', function () {
    $company = Company::factory()->create();
    app(ModuleActivation::class)->set($company, 'public_notices', true, platformAdmin());
    $notice = comparableNotice();
    $this->mock(PncpSyncRunner::class, fn ($m) => $m->shouldReceive('liveItems')->andReturn([
        ['number' => 1, 'description' => 'Papel A4', 'quantity' => 10.0, 'unit' => 'RESMA', 'estimated_unit_price' => 25.5],
    ]));

    $this->actingAs(companyAdminFor($company))
        ->get(route('public-notices.items.compare', $notice->uuid))
        ->assertOk()
        ->assertSee('Os itens estão iguais aos do PNCP.')
        ->assertDontSee('Atualizar itens');
});

it('shows an error and no update when the PNCP does not answer', function () {
    $company = Company::factory()->create();
    app(ModuleActivation::class)->set($company, 'public_notices', true, platformAdmin());
    $notice = comparableNotice();
    $this->mock(PncpSyncRunner::class, fn ($m) => $m->shouldReceive('liveItems')->andReturn(null));

    $this->actingAs(companyAdminFor($company))
        ->get(route('public-notices.items.compare', $notice->uuid))
        ->assertOk()
        ->assertSee('Não foi possível consultar o PNCP agora.')
        ->assertDontSee('Atualizar itens');
});

it('updates the saved items from the PNCP when the user asks', function () {
    $company = Company::factory()->create();
    app(ModuleActivation::class)->set($company, 'public_notices', true, platformAdmin());
    $notice = comparableNotice();
    $this->mock(PncpSyncRunner::class, fn ($m) => $m->shouldReceive('collectNow')->once()->andReturn('collected'));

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
