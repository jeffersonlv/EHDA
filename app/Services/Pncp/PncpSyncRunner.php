<?php

namespace App\Services\Pncp;

use App\Models\Pncp\PncpSyncCursor;
use App\Models\Pncp\PncpSyncRun;
use App\Models\Pncp\PublicNotice;
use App\Models\Pncp\PublicNoticeFile;
use App\Models\Pncp\PublicNoticeItem;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Coletor do PNCP (ADR-0023). Uma execução respeita o limite de tempo, grava de forma idempotente pelo número
 * de controle e, em 429 ou 5xx, salva o ponto e entra em espera. Ordem de prioridade:
 * (1) atualização das listas, (2) carga inicial, (3) itens, (4) arquivos; depois, limpeza diária.
 */
class PncpSyncRunner
{
    private const PAGE_SIZE = 50;

    private const MAX_PAGES_PER_DETAIL = 20;

    private array $stats = [];

    private ?float $lastCallAt = null;

    /** Comparação feita pelo usuário (ADR-0025): sem a pausa entre chamadas do cron, que cabe no orçamento de 25 s. */
    private bool $interactive = false;

    public function __construct(
        private readonly PncpClient $client,
        private readonly PncpRecordMapper $mapper,
        private readonly PncpSyncLock $lock,
        private readonly PncpSpaceGuard $space,
        private readonly PncpCleanup $cleanup,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function run(CarbonImmutable $deadline): array
    {
        return $this->execute('cycle', $this->lock, fn () => $this->cycle($deadline));
    }

    /**
     * Job próprio dos itens (cron "ehda:pncp-items"). Roda separado das listas para não ficar atrás delas.
     *
     * @return array<string, mixed>
     */
    public function runItems(CarbonImmutable $deadline): array
    {
        return $this->execute('items', new PncpSyncLock('items'), fn () => $this->itemsCycle($deadline));
    }

    /**
     * Clique "Buscar itens agora" (ADR-0024): busca os itens desta licitação já, sem esperar o cron.
     * Se a trava do coletor de itens estiver ocupada, a API não responder no prazo ou houver erro, a licitação
     * fica na fila e o cron tenta depois.
     *
     * @return 'collected'|'queued'
     */
    public function collectNow(PublicNotice $notice): string
    {
        $lock = new PncpSyncLock('items');

        if (! $lock->acquire()) {
            return 'queued';
        }

        $this->stats = ['calls' => 0, 'stored' => 0, 'changed' => 0, 'errors' => 0, 'rate_limited' => 0, 'messages' => []];

        try {
            if ($this->space->stopsCollection()) {
                return 'queued';
            }

            $stored = $this->collectOne('items', $notice, CarbonImmutable::now()->addSeconds(25), 'items_collected_at');

            return $stored === null ? 'queued' : 'collected';
        } catch (\Throwable) {
            return 'queued';
        } finally {
            $lock->release();
        }
    }

    /**
     * @param  \Closure(): string  $work
     * @return array<string, mixed>
     */
    private function execute(string $kind, PncpSyncLock $lock, \Closure $work): array
    {
        $this->stats = ['calls' => 0, 'stored' => 0, 'changed' => 0, 'errors' => 0, 'rate_limited' => 0, 'messages' => []];

        if (! $lock->acquire()) {
            return ['status' => 'skipped', 'message' => 'Outra execução do coletor está em andamento.'] + $this->stats;
        }

        $record = PncpSyncRun::query()->create(['kind' => $kind, 'started_at' => now(), 'status' => 'running']);
        $status = 'ok';

        try {
            $status = $work();
        } catch (\Throwable $e) {
            $status = 'error';
            $this->stats['messages'][] = 'Falha inesperada: '.$e::class;
        } finally {
            $lock->release();

            $record->update([
                'finished_at' => now(),
                'calls' => $this->stats['calls'],
                'stored' => $this->stats['stored'],
                'changed' => $this->stats['changed'],
                'errors' => $this->stats['errors'],
                'rate_limited' => $this->stats['rate_limited'],
                'status' => $status,
                'message' => mb_substr(implode(' ', $this->stats['messages']), 0, 500) ?: null,
            ]);
        }

        return ['status' => $status, 'message' => implode(' ', $this->stats['messages'])] + $this->stats;
    }

    private function cycle(CarbonImmutable $deadline): string
    {
        $modalities = (array) config('pncp.modalidades');

        // (1) Atualização das listas, a cada 2 horas, relendo desde o dia anterior.
        foreach ($modalities as $modality) {
            $result = $this->listing('updates', $modality, $deadline, '/api/consulta/v1/contratacoes/atualizacao', true);

            if ($result !== 'done') {
                return $result;
            }
        }

        // (2) Carga inicial: propostas abertas, uma vez por modalidade.
        foreach ($modalities as $modality) {
            $result = $this->listing('initial', $modality, $deadline, '/api/consulta/v1/contratacoes/proposta', false);

            if ($result !== 'done') {
                return $result;
            }
        }

        // Os itens não ficam aqui: têm job próprio (runItems), para não esperar a carga das listas terminar.

        // Anexos: a tela aponta para o PNCP, então a coleta só roda se ligada (PNCP_COLLECT_FILES, padrão desligada).
        if ((bool) config('pncp.collect_files')) {
            $result = $this->details('files', $deadline);

            if ($result !== 'done') {
                return $result;
            }
        }

        $this->dailyCleanup($deadline);

        return 'ok';
    }

    private function itemsCycle(CarbonImmutable $deadline): string
    {
        $result = $this->details('items', $deadline);

        return $result === 'done' ? 'ok' : $result;
    }

    /**
     * Percorre as páginas de uma consulta de listas. Devolve 'done' se terminou, ou o estado para parar.
     */
    private function listing(string $kind, int $modality, CarbonImmutable $deadline, string $path, bool $incremental): string
    {
        $key = "{$kind}:{$modality}";
        $cursor = $this->cursor($key);

        if ($incremental) {
            if (! $this->due($cursor, (int) config('pncp.update_every_minutes'))) {
                return 'done';
            }
        } elseif ($cursor->last_success_at !== null) {
            return 'done';
        }

        if (! $this->dueRetry($cursor)) {
            return 'paused';
        }

        $now = CarbonImmutable::now();

        if ($incremental && $cursor->period_from === null) {
            $start = ($cursor->last_success_at ?? $now)->copy()->subDays((int) config('pncp.update_overlap_days'));
            $cursor->period_from = $start->toDateString();
            $cursor->period_to = $now->toDateString();
            $cursor->save();
        }

        while (true) {
            if (! $this->canCall($deadline)) {
                return 'time_up';
            }

            $query = ['codigoModalidadeContratacao' => $modality, 'pagina' => $cursor->page, 'tamanhoPagina' => self::PAGE_SIZE];

            if ($incremental) {
                $query += ['dataInicial' => $cursor->period_from->format('Ymd'), 'dataFinal' => $cursor->period_to->format('Ymd')];
            } else {
                $query += ['dataFinal' => $now->addYears(2)->format('Ymd')];
            }

            try {
                $body = $this->call($path, $query);
            } catch (PncpException $e) {
                return $this->pause($cursor, $e);
            }

            foreach ((array) ($body['data'] ?? []) as $row) {
                if (! is_array($row)) {
                    continue;
                }

                $this->storeNotice($row, $now);
            }

            $pagesLeft = (int) ($body['paginasRestantes'] ?? 0);

            if (empty($body['data']) || $pagesLeft <= 0) {
                $cursor->period_from = null;
                $cursor->period_to = null;
                $this->succeeded($cursor, 1);

                return 'done';
            }

            $cursor->page++;
            $cursor->save();
        }
    }

    /**
     * Itens ou arquivos das licitações abertas, quando nunca foram coletados ou quando a data de atualização mudou.
     *
     * Itens: pedidos do botão "Buscar itens agora" passam na frente da carga, e uma licitação que falha espera
     * no seu próprio prazo (items_retry_at) sem travar as demais. Dois erros seguidos indicam a API fora do ar,
     * então aí sim a coleta para e entra em espera.
     */
    private function details(string $kind, CarbonImmutable $deadline): string
    {
        $cursor = $this->cursor($kind);

        if (! $this->dueRetry($cursor)) {
            return 'paused';
        }

        if ($kind === 'files' && $this->space->stopsCollection()) {
            $this->stats['messages'][] = 'Coleta de arquivos parada: limite de espaço do banco pncp.';

            return 'done';
        }

        if ($kind === 'items' && $this->space->stopsCollection()) {
            $this->stats['messages'][] = 'Coleta de itens parada: limite de espaço do banco pncp.';

            return 'done';
        }

        $collectedColumn = $kind === 'items' ? 'items_collected_at' : 'files_collected_at';
        $updateColumn = $kind === 'items' ? 'items_for_update_at' : 'files_for_update_at';

        $query = PublicNotice::query()
            ->where('is_valid', true)
            ->where('proposals_close_at', '>', now())
            ->where(function ($query) use ($collectedColumn, $updateColumn) {
                $query->whereNull($collectedColumn)
                    ->orWhereColumn($updateColumn, '>', $collectedColumn);
            });

        if ($kind === 'items') {
            $query->where(fn ($q) => $q->whereNull('items_retry_at')->orWhere('items_retry_at', '<=', now()))
                ->orderByRaw('CASE WHEN items_for_update_at IS NULL THEN 1 ELSE 0 END')
                ->orderBy('items_for_update_at')
                ->orderBy('proposals_close_at');
        } else {
            $query->orderBy('proposals_close_at');
        }

        $notices = $query->limit(200)->get();

        $consecutiveFailures = 0;

        foreach ($notices as $notice) {
            if (! $this->canCall($deadline)) {
                return 'time_up';
            }

            if ($this->space->stopsCollection()) {
                $this->stats['messages'][] = 'Coleta de '.($kind === 'items' ? 'itens' : 'arquivos').' parada: limite de espaço do banco pncp.';

                return 'done';
            }

            try {
                $stored = $this->collectOne($kind, $notice, $deadline, $collectedColumn);
            } catch (PncpException $e) {
                if ($e->kind === PncpException::RATE_LIMITED || ($kind === 'files' && $e->pausesRun())) {
                    return $this->pause($cursor, $e);
                }

                if ($e->pausesRun()) {
                    if (++$consecutiveFailures >= 2) {
                        return $this->pause($cursor, $e);
                    }

                    $this->deferItems($notice, $e->getMessage());

                    continue;
                }

                // Erro isolado (ex.: 404) não para as demais licitações; marca como coletada para não repetir.
                $this->stats['errors']++;
                $notice->forceFill([$collectedColumn => now()])->save();

                continue;
            } catch (\Throwable $e) {
                // Erro inesperado numa licitação (ex.: gravação recusada): ela espera e as demais seguem.
                if ($kind === 'files' || ++$consecutiveFailures >= 2) {
                    throw $e;
                }

                $this->deferItems($notice, 'erro interno: '.$e::class);

                continue;
            }

            if ($stored === null) {
                return 'time_up';
            }

            $consecutiveFailures = 0;
            $this->stats['stored'] += $stored;
        }

        $this->succeeded($cursor, 1);

        return 'done';
    }

    /**
     * Edital e itens desta licitação lidos do PNCP agora, sem gravar nada (comparação com o banco local, ADR-0025).
     * Devolve ['notice' => campos do edital, 'items' => itens mapeados], ou null se a API não respondeu no prazo ou houve erro.
     *
     * @return array{notice: array<string, mixed>, items: list<array<string, mixed>>}|null
     */
    public function liveSnapshot(PublicNotice $notice, CarbonImmutable $deadline): ?array
    {
        $this->stats = ['calls' => 0, 'stored' => 0, 'changed' => 0, 'errors' => 0, 'rate_limited' => 0, 'messages' => []];
        $this->interactive = true;

        try {
            $fields = $this->fetchNotice($notice, $deadline);
            $rows = $fields === null ? null : $this->fetchAllPages(
                $this->detailPath($notice, 'items'),
                $deadline,
                (int) config('pncp.items_page_size', 500),
            );
        } catch (\Throwable $e) {
            Log::warning('Comparação com o PNCP falhou.', [
                'notice_id' => $notice->id,
                'error' => $e instanceof PncpException ? $e->kind : $e::class,
            ]);

            return null;
        } finally {
            $this->interactive = false;
        }

        if ($fields === null) {
            Log::info('Comparação com o PNCP sem resposta no prazo ou com registro inválido.', ['notice_id' => $notice->id, 'items_read' => $rows !== null]);
        }

        if ($fields === null || $rows === null) {
            return null;
        }

        return [
            'notice' => $fields,
            'items' => collect($rows)->map(fn (array $row) => $this->mapper->item($row))->filter()->values()->all(),
        ];
    }

    /**
     * Clique "Atualizar" da comparação (ADR-0025): grava os dados do edital lidos do PNCP e depois os itens,
     * com a mesma trava e a mesma guarda do "Buscar itens agora". Não mexe em items_for_update_at, para o cron
     * continuar vendo a mudança de data de atualização. Devolve 'collected' ou 'queued'.
     *
     * @return 'collected'|'queued'
     */
    public function refreshNow(PublicNotice $notice): string
    {
        $lock = new PncpSyncLock('items');

        if (! $lock->acquire()) {
            return 'queued';
        }

        $this->stats = ['calls' => 0, 'stored' => 0, 'changed' => 0, 'errors' => 0, 'rate_limited' => 0, 'messages' => []];

        try {
            if ($this->space->stopsCollection()) {
                return 'queued';
            }

            $deadline = CarbonImmutable::now()->addSeconds(25);
            $fields = $this->fetchNotice($notice, $deadline);

            if ($fields === null) {
                return 'queued';
            }

            $notice->forceFill(Arr::except($fields, ['pncp_updated_at']))->save();

            $stored = $this->collectOne('items', $notice, $deadline, 'items_collected_at');

            return $stored === null ? 'queued' : 'collected';
        } catch (\Throwable) {
            return 'queued';
        } finally {
            $lock->release();
        }
    }

    /**
     * Campos do edital como o PNCP tem agora (consulta da compra). Null se o prazo acabou, a API falhou ou o registro é inválido.
     *
     * @return array<string, mixed>|null
     */
    private function fetchNotice(PublicNotice $notice, CarbonImmutable $deadline): ?array
    {
        if (! $this->canCall($deadline)) {
            return null;
        }

        $body = $this->call($this->noticePath($notice), []);

        return $this->mapper->fields($body);
    }

    private function noticePath(PublicNotice $notice): string
    {
        return "/api/consulta/v1/orgaos/{$notice->org_cnpj}/compras/{$notice->year}/{$notice->sequence}";
    }

    private function detailPath(PublicNotice $notice, string $kind): string
    {
        return "/api/pncp/v1/orgaos/{$notice->org_cnpj}/compras/{$notice->year}/{$notice->sequence}/".($kind === 'items' ? 'itens' : 'arquivos');
    }

    /**
     * Busca e grava os itens ou arquivos de uma licitação. Devolve quantos registros gravou, ou null se o tempo acabou.
     */
    private function collectOne(string $kind, PublicNotice $notice, CarbonImmutable $deadline, string $collectedColumn): ?int
    {
        $rows = $this->fetchAllPages(
            $this->detailPath($notice, $kind),
            $deadline,
            $kind === 'items' ? (int) config('pncp.items_page_size', 500) : self::PAGE_SIZE,
        );

        if ($rows === null) {
            return null;
        }

        DB::connection('pncp')->transaction(function () use ($notice, $kind, $rows, $collectedColumn) {
            if ($kind === 'items') {
                PublicNoticeItem::query()->where('public_notice_id', $notice->id)->delete();

                foreach ($rows as $row) {
                    $fields = $this->mapper->item($row);

                    if ($fields !== null) {
                        PublicNoticeItem::query()->updateOrCreate(
                            ['public_notice_id' => $notice->id, 'number' => $fields['number']],
                            $fields,
                        );
                    }
                }
            } else {
                PublicNoticeFile::query()->where('public_notice_id', $notice->id)->delete();

                foreach ($rows as $row) {
                    $fields = $this->mapper->file($row);

                    if ($fields !== null) {
                        PublicNoticeFile::query()->create(['public_notice_id' => $notice->id] + $fields);
                    }
                }
            }

            $collected = [$collectedColumn => now()];

            if ($kind === 'items') {
                $collected += ['items_attempts' => 0, 'items_retry_at' => null];
            }

            $notice->forceFill($collected)->save();
        });

        return count($rows);
    }

    /**
     * Uma licitação falhou: ela espera no próprio prazo (mesma escada de backoff) e sai da frente da fila.
     */
    private function deferItems(PublicNotice $notice, string $reason): void
    {
        $steps = (array) config('pncp.backoff_minutes');
        $attempts = (int) $notice->items_attempts + 1;
        $wait = $steps[min($attempts, count($steps)) - 1];

        $notice->forceFill([
            'items_attempts' => $attempts,
            'items_retry_at' => now()->addMinutes($wait),
        ])->save();

        $this->stats['errors']++;
        $this->stats['messages'][] = "Itens de {$notice->pncp_control_number} adiados ({$reason}): nova tentativa após {$wait} min.";
    }

    /**
     * @return list<array<string, mixed>>|null null se o tempo acabou no meio
     */
    /**
     * Com tamanho de página grande, a maioria das licitações cabe em uma chamada. Com 50 por página, uma
     * licitação de 300 itens levaria seis chamadas (30 s) e, sem progresso salvo, nunca terminaria no minuto.
     */
    private function fetchAllPages(string $path, CarbonImmutable $deadline, int $pageSize): ?array
    {
        $all = [];

        for ($page = 1; $page <= self::MAX_PAGES_PER_DETAIL; $page++) {
            if (! $this->canCall($deadline)) {
                return null;
            }

            $body = $this->call($path, ['pagina' => $page, 'tamanhoPagina' => $pageSize]);

            $rows = array_values(array_filter($body, 'is_array'));
            $all = array_merge($all, $rows);

            if (count($rows) < $pageSize) {
                break;
            }
        }

        return $all;
    }

    private function storeNotice(array $row, CarbonImmutable $now): void
    {
        $fields = $this->mapper->notice($row, $now);

        if ($fields === null) {
            return;
        }

        $existing = PublicNotice::query()->where('pncp_control_number', $fields['pncp_control_number'])->first();

        if ($existing === null) {
            PublicNotice::query()->create(['uuid' => (string) Str::uuid()] + $fields);
            $this->stats['stored']++;

            return;
        }

        $changed = $fields['pncp_updated_at'] !== null
            && ($existing->pncp_updated_at === null || $existing->pncp_updated_at->ne($fields['pncp_updated_at']));

        if ($changed) {
            // Data de atualização mudou: recolhe itens e arquivos de novo (ADR-0023).
            $fields['items_for_update_at'] = $now;
            $fields['files_for_update_at'] = $now;
            $this->stats['changed']++;
        }

        $existing->forceFill($fields)->save();
    }

    private function call(string $path, array $query): array
    {
        $interval = (float) config('pncp.http.min_interval_seconds', 5);

        if (! $this->interactive && $this->lastCallAt !== null && $interval > 0) {
            $wait = $interval - (microtime(true) - $this->lastCallAt);

            if ($wait > 0) {
                usleep((int) ($wait * 1_000_000));
            }
        }

        $this->lastCallAt = microtime(true);
        $this->stats['calls']++;

        try {
            return $this->client->get($path, $query);
        } catch (PncpException $e) {
            if ($e->kind === PncpException::RATE_LIMITED) {
                $this->stats['rate_limited']++;
            }

            throw $e;
        }
    }

    private function pause(PncpSyncCursor $cursor, PncpException $e): string
    {
        $this->stats['errors']++;

        $steps = (array) config('pncp.backoff_minutes');
        $cursor->backoff_step = min($cursor->backoff_step + 1, count($steps));
        $cursor->retry_at = now()->addMinutes($steps[$cursor->backoff_step - 1]);
        $cursor->last_error = mb_substr($e->getMessage(), 0, 255);
        $cursor->save();

        $this->stats['messages'][] = "Pausado ({$e->kind}): nova tentativa após {$steps[$cursor->backoff_step - 1]} min.";

        return 'paused';
    }

    private function succeeded(PncpSyncCursor $cursor, int $page): void
    {
        $cursor->forceFill([
            'page' => $page,
            'last_success_at' => now(),
            'backoff_step' => 0,
            'retry_at' => null,
            'last_error' => null,
        ])->save();
    }

    private function dailyCleanup(CarbonImmutable $deadline): void
    {
        $cursor = $this->cursor('cleanup');

        if (! $this->due($cursor, 24 * 60)) {
            return;
        }

        $removed = $this->cleanup->run(CarbonImmutable::now());
        $this->stats['messages'][] = "Limpeza: {$removed} licitações encerradas removidas.";

        if ($this->space->alertAtPercent()) {
            $this->stats['messages'][] = 'Alerta: banco pncp acima de '.config('pncp.space_alert_percent').'% do limite.';
        }

        $this->succeeded($cursor, 1);
    }

    private function cursor(string $key): PncpSyncCursor
    {
        // Os padrões do banco não chegam ao modelo recém-criado: página e espera precisam ser explícitas.
        return PncpSyncCursor::query()->firstOrCreate(['key' => $key], ['page' => 1, 'backoff_step' => 0]);
    }

    private function due(PncpSyncCursor $cursor, int $everyMinutes): bool
    {
        return $cursor->last_success_at === null
            || $cursor->last_success_at->lessThanOrEqualTo(now()->subMinutes($everyMinutes));
    }

    private function dueRetry(PncpSyncCursor $cursor): bool
    {
        return $cursor->retry_at === null || $cursor->retry_at->lessThanOrEqualTo(now());
    }

    private function canCall(CarbonImmutable $deadline): bool
    {
        return CarbonImmutable::now()->addSeconds((int) config('pncp.http.timeout_seconds', 20))->lessThanOrEqualTo($deadline);
    }
}
