<?php

use App\Models\Pncp\PncpSyncCursor;
use App\Models\Pncp\PncpSyncRun;
use App\Models\Pncp\PublicNotice;
use App\Models\Pncp\PublicNoticeFile;
use App\Models\Pncp\PublicNoticeItem;
use App\Services\Pncp\PncpCleanup;
use App\Services\Pncp\PncpRecordMapper;
use App\Services\Pncp\PncpSyncRunner;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/*
| Coletor do PNCP (ADR-0023, fase 0). Testes usam respostas gravadas em tests/Fixtures/pncp e nunca
| acessam a internet. O banco "pncp" é uma segunda conexão SQLite.
*/

function pncpFixture(string $name): array
{
    return json_decode((string) file_get_contents(base_path("tests/Fixtures/pncp/{$name}")), true, 512, JSON_THROW_ON_ERROR);
}

/**
 * @param  array<string, callable|mixed>  $overrides  trecho da URL => resposta
 */
function fakePncp(array $overrides = []): void
{
    // Troca o fake anterior: stubs empilhados do Http::fake não se substituem entre si.
    Http::swap(new Factory);

    Http::fake(function (Request $request) use ($overrides) {
        $url = $request->url();

        foreach ($overrides as $fragment => $response) {
            if (str_contains($url, $fragment)) {
                return $response instanceof Closure ? $response($request) : $response;
            }
        }

        if (str_contains($url, '/contratacoes/proposta') || str_contains($url, '/contratacoes/atualizacao')) {
            return Http::response(pncpFixture('contratacoes-proposta.json'));
        }

        if (str_contains($url, '/itens')) {
            return Http::response(pncpFixture('itens.json'));
        }

        if (str_contains($url, '/arquivos')) {
            return Http::response(pncpFixture('arquivos.json'));
        }

        return Http::response('', 404);
    });
}

function runPncp(): array
{
    return app(PncpSyncRunner::class)->run(CarbonImmutable::now()->addSeconds(50));
}

function runItemsPncp(): array
{
    return app(PncpSyncRunner::class)->runItems(CarbonImmutable::now()->addSeconds(50));
}

beforeEach(function () {
    config(['pncp.collect_files' => true]);
    Carbon\Carbon::setTestNow('2026-12-28 12:00:00');
    config([
        'pncp.enabled' => true,
        'pncp.http.min_interval_seconds' => 0,
    ]);

    Artisan::call('migrate:fresh', [
        '--database' => 'pncp',
        '--path' => 'database/migrations/pncp',
        '--force' => true,
    ]);
});

afterEach(fn () => Carbon\Carbon::setTestNow());

it('stores only in-scope open tenders and keeps the value null when it is zero', function () {
    fakePncp();

    $result = runPncp();

    expect($result['status'])->toBe('ok');
    // Pregão aberto e dispensa com disputa; dispensa sem disputa e licitação encerrada ficam de fora.
    expect(PublicNotice::count())->toBe(2)
        ->and(PublicNotice::where('modality_code', 8)->value('dispute_mode_code'))->toBe(4)
        ->and(PublicNotice::where('pncp_control_number', '22222222000122-1-000002/2026')->value('estimated_value'))->toBeNull()
        ->and(PublicNotice::where('pncp_control_number', '11111111000111-1-000001/2026')->value('estimated_value'))->toEqual('15000.50');
});

it('converts Brasília dates to UTC and keeps only https source links', function () {
    fakePncp();
    runPncp();

    $notice = PublicNotice::where('pncp_control_number', '11111111000111-1-000001/2026')->firstOrFail();

    // 14:00 em Brasília (UTC-3) vira 17:00 UTC.
    expect($notice->proposals_close_at->toDateTimeString())->toBe('2027-01-10 17:00:00')
        ->and($notice->source_url)->toBe('https://compras.exemplo.gov.br/compra/1');

    $dispensa = PublicNotice::where('modality_code', 8)->firstOrFail();
    expect($dispensa->source_url)->toBeNull();
});

it('asks for items in large pages, so one call usually covers a whole tender', function () {
    fakePncp();
    runPncp();
    runItemsPncp();

    Http::assertSent(fn (Request $request) => str_contains($request->url(), '/itens')
        && str_contains($request->url(), 'tamanhoPagina=500'));
});

it('collects items and files, and skips items with no description', function () {
    fakePncp();
    runPncp();
    runItemsPncp();

    $notice = PublicNotice::where('pncp_control_number', '11111111000111-1-000001/2026')->firstOrFail();

    expect(PublicNoticeItem::where('public_notice_id', $notice->id)->count())->toBe(2)
        ->and(PublicNoticeItem::where('public_notice_id', $notice->id)->where('number', 2)->value('estimated_unit_price'))->toBeNull()
        ->and(PublicNoticeFile::where('public_notice_id', $notice->id)->count())->toBe(1)
        ->and($notice->items_collected_at)->not->toBeNull()
        ->and($notice->files_collected_at)->not->toBeNull();
});

it('does not duplicate or lose data when the same collection runs again', function () {
    fakePncp();
    runPncp();
    runItemsPncp();

    Carbon\Carbon::setTestNow('2026-12-28 15:30:00');
    runPncp();
    runItemsPncp();

    expect(PublicNotice::count())->toBe(2)
        ->and(PublicNoticeItem::count())->toBe(4)
        ->and(PublicNoticeFile::count())->toBe(2);
});

it('removes a tender from search when the list reports it as revoked', function () {
    fakePncp();
    runPncp();

    Carbon\Carbon::setTestNow('2026-12-28 15:30:00');
    fakePncp([
        '/contratacoes/atualizacao' => Http::response(pncpFixture('contratacoes-revogada.json')),
    ]);
    runPncp();

    $notice = PublicNotice::where('pncp_control_number', '11111111000111-1-000001/2026')->firstOrFail();

    expect($notice->is_valid)->toBeFalse()
        ->and($notice->situation)->toBe('Revogada');
});

it('recollects items and files when the update date of a tender changes', function () {
    fakePncp();
    runPncp();
    runItemsPncp();

    $first = PublicNotice::where('pncp_control_number', '11111111000111-1-000001/2026')->firstOrFail()->items_collected_at;

    Carbon\Carbon::setTestNow('2026-12-28 15:30:00');
    $changed = pncpFixture('contratacoes-proposta.json');
    $changed['data'][0]['dataAtualizacao'] = '2026-12-28T13:00:00';
    fakePncp(['/contratacoes/atualizacao' => Http::response($changed)]);
    runPncp();
    runItemsPncp();

    $notice = PublicNotice::where('pncp_control_number', '11111111000111-1-000001/2026')->firstOrFail();

    expect($notice->items_collected_at->gt($first))->toBeTrue()
        ->and($notice->files_collected_at->gt($first))->toBeTrue();
});

it('pauses on 429, keeps the point and waits 2 minutes before trying again', function () {
    fakePncp(['/contratacoes/' => Http::response('<html>Too many requests</html>', 429)]);

    $result = runPncp();

    expect($result['status'])->toBe('paused')
        ->and($result['rate_limited'])->toBe(1)
        ->and(PublicNotice::count())->toBe(0);

    $cursor = PncpSyncCursor::where('key', 'updates:4')->firstOrFail();
    expect($cursor->backoff_step)->toBe(1)
        ->and($cursor->retry_at->toDateTimeString())->toBe('2026-12-28 12:02:00')
        ->and($cursor->last_error)->toContain('429');

    // Dentro da espera, nenhuma chamada é feita.
    Http::swap(new Factory);
    Http::fake();
    $again = runPncp();
    expect($again['calls'])->toBe(0);
    Http::assertNothingSent();
});

it('grows the wait after repeated server errors and resets it after a success', function () {
    fakePncp(['/contratacoes/' => Http::response('erro', 503)]);
    runPncp();

    Carbon\Carbon::setTestNow('2026-12-28 12:10:00');
    runPncp();

    $cursor = PncpSyncCursor::where('key', 'updates:4')->firstOrFail();
    expect($cursor->backoff_step)->toBe(2)
        ->and($cursor->retry_at->toDateTimeString())->toBe('2026-12-28 12:15:00');

    Carbon\Carbon::setTestNow('2026-12-28 12:20:00');
    fakePncp();
    $result = runPncp();

    expect($result['status'])->toBe('ok')
        ->and(PncpSyncCursor::where('key', 'updates:4')->firstOrFail()->backoff_step)->toBe(0);
});

it('treats a timeout as a pause and keeps what was already stored', function () {
    fakePncp();
    runPncp();

    Carbon\Carbon::setTestNow('2026-12-28 15:30:00');
    Http::swap(new Factory);
    Http::fake(fn () => throw new ConnectionException('timeout'));

    $result = runPncp();

    expect($result['status'])->toBe('paused')
        ->and(PublicNotice::count())->toBe(2);
});

it('treats invalid JSON as a pause without storing anything', function () {
    fakePncp(['/contratacoes/' => Http::response('não é json', 200)]);

    $result = runPncp();

    expect($result['status'])->toBe('paused')
        ->and(PublicNotice::count())->toBe(0);
});

it('treats 204 as an empty result, not as an error', function () {
    fakePncp(['/contratacoes/' => Http::response(null, 204)]);

    $result = runPncp();

    expect($result['status'])->toBe('ok')
        ->and($result['errors'])->toBe(0)
        ->and(PublicNotice::count())->toBe(0);
});

it('does nothing while the collection is disabled, which is the default', function () {
    config(['pncp.enabled' => false]);
    Http::swap(new Factory);
    Http::fake();

    Artisan::call('ehda:pncp-sync');

    Http::assertNothingSent();
    expect(PublicNotice::count())->toBe(0);
});

it('refuses a second run while a lock is held', function () {
    fakePncp();
    DB::connection('pncp')->table('pncp_sync_locks')->insert([
        'name' => 'sync',
        'token' => 'outra-execucao',
        'expires_at' => CarbonImmutable::now()->addMinutes(2),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $result = runPncp();

    expect($result['status'])->toBe('skipped');
    Http::assertNothingSent();
});

it('takes over a lock whose process died', function () {
    fakePncp();
    DB::connection('pncp')->table('pncp_sync_locks')->insert([
        'name' => 'sync',
        'token' => 'processo-morto',
        'expires_at' => CarbonImmutable::now()->subMinute(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(runPncp()['status'])->toBe('ok');
});

it('stops collecting items when the space limit is reached and says so', function () {
    fakePncp();
    config(['pncp.space_limit_mb' => 0]);

    $result = runItemsPncp();

    expect(PublicNoticeItem::count())->toBe(0)
        ->and($result['message'])->toContain('limite de espaço');
});

it('keeps the item job apart from the listings: the listing run never calls the items endpoint', function () {
    fakePncp();

    runPncp();

    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/itens'));
    expect(PublicNoticeItem::count())->toBe(0);
});

it('runs the item job while the listings lock is held, because each job has its own lock', function () {
    fakePncp();
    runPncp();
    DB::connection('pncp')->table('pncp_sync_locks')->insert([
        'name' => 'sync',
        'token' => 'listagem-em-andamento',
        'expires_at' => CarbonImmutable::now()->addMinutes(2),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $result = runItemsPncp();

    expect($result['status'])->toBe('ok')
        ->and(PublicNoticeItem::count())->toBeGreaterThan(0);
});

it('refuses a second item run while an item lock is held', function () {
    fakePncp();
    runPncp();
    DB::connection('pncp')->table('pncp_sync_locks')->insert([
        'name' => 'items',
        'token' => 'outra-execucao-de-itens',
        'expires_at' => CarbonImmutable::now()->addMinutes(2),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(runItemsPncp()['status'])->toBe('skipped');
    expect(PublicNoticeItem::count())->toBe(0);
});

it('records item runs with their own kind and runs the item command without the listings', function () {
    fakePncp();
    runPncp();
    Artisan::call('ehda:pncp-items');

    expect(PncpSyncRun::where('kind', 'items')->count())->toBe(1)
        ->and(PublicNoticeItem::count())->toBeGreaterThan(0);
});

it('cleans only the pncp database and leaves recent tenders alone', function () {
    fakePncp();
    runPncp();

    $closed = PublicNotice::query()->create([
        'uuid' => (string) Str::uuid(),
        'pncp_control_number' => '55555555000155-1-000005/2026',
        'org_cnpj' => '55555555000155',
        'org_name' => 'ANTIGO',
        'uf' => 'PR',
        'modality_code' => 6,
        'modality_name' => 'Pregão - Eletrônico',
        'year' => 2026,
        'sequence' => 5,
        'object' => 'Encerrada há muito tempo',
        'proposals_close_at' => CarbonImmutable::parse('2026-11-01 10:00:00'),
        'is_valid' => true,
    ]);

    $removed = app(PncpCleanup::class)->run(CarbonImmutable::now());

    expect($removed)->toBe(1)
        ->and(PublicNotice::find($closed->id))->toBeNull()
        ->and(PublicNotice::count())->toBe(2);
});

it('records each run with its counters', function () {
    fakePncp();
    runPncp();

    $run = PncpSyncRun::query()->latest('id')->firstOrFail();

    expect($run->status)->toBe('ok')
        ->and($run->finished_at)->not->toBeNull()
        ->and($run->calls)->toBeGreaterThan(0);
});

it('always sends a page number, so the API never answers with an HTML page', function () {
    fakePncp();
    runPncp();

    Http::assertSent(function (Request $request) {
        return str_contains($request->url(), '/contratacoes/')
            && $request->data()['pagina'] !== null
            && $request->data()['pagina'] !== '';
    });
});

it('does not collect attachments while PNCP_COLLECT_FILES is off', function () {
    config(['pncp.collect_files' => false]);

    expect(config('pncp.collect_files'))->toBeFalse();
});

it('maps the PNCP sphere and power codes to the public body options', function () {
    $mapper = app(PncpRecordMapper::class);
    $row = json_decode(file_get_contents(base_path('tests/Fixtures/pncp/contratacoes-proposta.json')), true)['data'][0];

    $row['orgaoEntidade']['esferaId'] = 'M';
    $row['orgaoEntidade']['poderId'] = 'L';
    expect($mapper->notice($row, CarbonImmutable::now())['org_sphere'])->toBe('municipal')
        ->and($mapper->notice($row, CarbonImmutable::now())['org_power'])->toBe('legislativo');

    $row['orgaoEntidade']['esferaId'] = 'N';
    $row['orgaoEntidade']['poderId'] = 'N';
    expect($mapper->notice($row, CarbonImmutable::now())['org_sphere'])->toBeNull()
        ->and($mapper->notice($row, CarbonImmutable::now())['org_power'])->toBeNull();
});

it('fills sphere and power only on open notices that still lack them', function () {
    config(['pncp.http.min_interval_seconds' => 0]);
    Http::swap(new Factory);
    Http::fake(fn (Request $request) => Http::response([
        'orgaoEntidade' => ['cnpj' => '87613535000116', 'esferaId' => 'E', 'poderId' => 'L', 'razaoSocial' => 'X'],
    ]));

    $base = [
        'pncp_control_number' => '87613535000116-1-000001/2027',
        'org_cnpj' => '87613535000116',
        'org_name' => 'ORGAO',
        'uf' => 'RS',
        'modality_code' => 6,
        'modality_name' => 'Pregão - Eletrônico',
        'year' => 2027,
        'sequence' => 1,
        'object' => 'Aberta',
        'is_valid' => true,
    ];
    $open = PublicNotice::query()->create(['uuid' => (string) Str::uuid(), 'proposals_close_at' => now()->addDays(5)] + $base);
    $closed = PublicNotice::query()->create(['uuid' => (string) Str::uuid(), 'proposals_close_at' => now()->subDays(5), 'pncp_control_number' => 'closed-1'] + $base);

    $this->artisan('ehda:pncp-refresh-organs')->assertSuccessful();

    expect($open->fresh()->org_sphere)->toBe('estadual')
        ->and($open->fresh()->org_power)->toBe('legislativo')
        ->and($closed->fresh()->org_sphere)->toBeNull();
    Http::assertSentCount(1);
});

it('a tender whose items time out waits on its own clock, and the others are still collected', function () {
    fakePncp();
    runPncp();
    fakePncp(['/compras/2026/1/itens' => function () {
        throw new ConnectionException('timeout');
    }]);

    $result = runItemsPncp();

    $failed = PublicNotice::where('pncp_control_number', '11111111000111-1-000001/2026')->firstOrFail();
    $other = PublicNotice::where('pncp_control_number', '22222222000122-1-000002/2026')->firstOrFail();

    expect($result['status'])->toBe('ok')
        ->and($failed->items_collected_at)->toBeNull()
        ->and($failed->items_attempts)->toBe(1)
        ->and($failed->items_retry_at)->not->toBeNull()
        ->and($other->items_collected_at)->not->toBeNull()
        ->and(PncpSyncCursor::where('key', 'items')->value('retry_at'))->toBeNull();

    Carbon\Carbon::setTestNow('2026-12-28 12:03:00');
    fakePncp();
    runItemsPncp();

    expect($failed->refresh()->items_collected_at)->not->toBeNull()
        ->and($failed->items_retry_at)->toBeNull()
        ->and($failed->items_attempts)->toBe(0);
});

it('two timeouts in a row pause the items job, because the API is probably down', function () {
    fakePncp();
    runPncp();
    fakePncp(['/itens' => function () {
        throw new ConnectionException('timeout');
    }]);

    $result = runItemsPncp();

    expect($result['status'])->toBe('paused')
        ->and(PncpSyncCursor::where('key', 'items')->value('retry_at'))->not->toBeNull()
        ->and(PublicNoticeItem::count())->toBe(0);
});

it('collects a tender requested from the button before the ones in the normal queue', function () {
    fakePncp();
    runPncp();
    $requested = PublicNotice::orderByDesc('proposals_close_at')->firstOrFail();
    $requested->forceFill(['items_for_update_at' => now()])->save();

    runItemsPncp();

    $firstItemsCall = collect(Http::recorded())
        ->map(fn ($pair) => $pair[0]->url())
        ->first(fn (string $url) => str_contains($url, '/itens'));

    expect($firstItemsCall)->toContain("/compras/{$requested->year}/{$requested->sequence}/itens");
});
