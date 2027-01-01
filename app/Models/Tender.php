<?php

namespace App\Models;

use App\Enums\TenderItemResult;
use App\Enums\TenderStatus;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUuid;
use App\Models\Contracts\GuardsDeletion;
use App\Support\CompanyClock;
use App\Support\Search;
use Carbon\CarbonImmutable;
use Database\Factories\TenderFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

/**
 * Edital (M2, ADR-0004/0010/0013).
 *
 * - session_at em UTC; o fuso da empresa só entra na entrada (CompanyClock) e na exibição.
 * - status/status_pending só pelo TenderStatusUpdater; created_by pelo TenderService
 *   (fora do $fillable). public_body_id é resolvido pelo UUID na empresa.
 */
class Tender extends Model implements GuardsDeletion
{
    /** @use HasFactory<TenderFactory> */
    use Auditable, BelongsToCompany, HasFactory, HasPublicUuid;

    /** Abas da lista (P3: "challenged" = lost com todos os itens impugnados). */
    public const TABS = ['all', 'pending', 'scheduled', 'won', 'lost', 'challenged'];

    /** Modos da lista: "list" (tabela, padrão) e "board" (quadro kanban por situação). */
    public const VIEWS = ['list', 'board'];

    /** Última escolha de Lista/Quadro neste navegador (cookie, 1 ano). */
    public const VIEW_COOKIE = 'tenders_view';

    /** Períodos da lista (P10: "recent" = padrão). */
    public const PERIODS = ['recent', 'next7', 'this_month', 'all', 'custom'];

    /**
     * @var list<string>
     */
    protected $fillable = ['number', 'uasg', 'object', 'portal', 'clarification'];

    /**
     * @var list<string>
     */
    protected array $auditSummarized = ['object', 'clarification'];

    /**
     * Instantes registrados na auditoria em UTC ISO-8601 (não só a data).
     *
     * @var list<string>
     */
    protected array $auditInstants = ['session_at'];

    protected function casts(): array
    {
        return [
            'session_at' => 'immutable_datetime',
            'status' => TenderStatus::class,
            'status_pending' => 'boolean',
        ];
    }

    public function publicBody(): BelongsTo
    {
        return $this->belongsTo(PublicBody::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(TenderItem::class)->orderBy('number');
    }

    /**
     * Documentos específicos deste edital (documents.tender_id).
     */
    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    /**
     * Documentos gerais anexados (pivot document_tender).
     */
    public function generalDocuments(): BelongsToMany
    {
        return $this->belongsToMany(Document::class)->withTimestamps();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Notas de empenho (M5a): base do scopeBindings das rotas aninhadas.
     */
    public function commitmentNotes(): HasMany
    {
        return $this->hasMany(CommitmentNote::class)->orderBy('issued_at')->orderBy('id');
    }

    public function commitmentNoteItems(): HasManyThrough
    {
        return $this->hasManyThrough(CommitmentNoteItem::class, CommitmentNote::class);
    }

    /**
     * Data e hora da sessão no fuso da empresa.
     */
    public function localSessionAt(Company $company): CarbonImmutable
    {
        return CompanyClock::toLocal($this->session_at, $company);
    }

    /**
     * Data local da sessão (Y-m-d) — base do alerta de validade (D7).
     */
    public function sessionDate(Company $company): string
    {
        return $this->localSessionAt($company)->toDateString();
    }

    public function sessionPassed(?CarbonImmutable $now = null): bool
    {
        return $this->session_at->lte($now ?? CarbonImmutable::now('UTC'));
    }

    /**
     * Prazo até a sessão (ou há quanto tempo ela terminou): em dias, ou em horas abaixo de 1 dia.
     *
     * @return array{passed: bool, unit: 'days'|'hours', amount: int}
     */
    public function sessionCountdown(?CarbonImmutable $now = null): array
    {
        $seconds = $this->session_at->getTimestamp() - ($now ?? CarbonImmutable::now('UTC'))->getTimestamp();
        $elapsed = abs($seconds);

        return [
            'passed' => $seconds <= 0,
            'unit' => $elapsed >= 86400 ? 'days' : 'hours',
            'amount' => $elapsed >= 86400 ? intdiv($elapsed, 86400) : intdiv($elapsed, 3600),
        ];
    }

    /**
     * Selo "Impugnado" (P3): lost e todos os itens challenged. Usa as contagens de
     * withResultCounts() quando carregadas.
     */
    public function isChallenged(): bool
    {
        if ($this->status !== TenderStatus::Lost) {
            return false;
        }

        if (array_key_exists('items_count', $this->attributes) && array_key_exists('challenged_items_count', $this->attributes)) {
            return $this->items_count > 0 && $this->challenged_items_count === $this->items_count;
        }

        return $this->items()->exists() && ! $this->items()->where('result', '!=', TenderItemResult::Challenged->value)->exists();
    }

    public function statusLabel(): string
    {
        return $this->isChallenged() ? __('tenders.status.challenged') : $this->status->label();
    }

    /**
     * Plano 2.8: resultado informado bloqueia (no M5, também nota de empenho).
     */
    public function deletionBlockers(): array
    {
        $blockers = [];

        if ($this->items()->where('result', '!=', TenderItemResult::Pending->value)->exists()) {
            $blockers[] = __('tenders.blockers.results');
        }

        // M3 (P4): item com orçamento vinculado bloqueia (histórico não se apaga).
        $withQuotes = $this->items()->whereHas('quotes')->count();

        if ($withQuotes > 0) {
            $blockers[] = trans_choice('quotes.blockers.tender', $withQuotes, ['count' => $withQuotes]);
        }

        // M4 (P7): item com simulação salva bloqueia.
        $withSimulations = $this->items()->whereHas('priceSimulations')->count();

        if ($withSimulations > 0) {
            $blockers[] = trans_choice('price_simulations.blockers.tender', $withSimulations, ['count' => $withSimulations]);
        }

        // M5 (2.9): nota de empenho bloqueia (FK restrict como rede de segurança).
        $notes = $this->commitmentNotes()->count();

        if ($notes > 0) {
            $blockers[] = trans_choice('post_sale.blockers.tender', $notes, ['count' => $notes]);
        }

        return $blockers;
    }

    /**
     * Contagens por resultado (sem N+1): items_count, informed_items_count e {result}_items_count.
     */
    public function scopeWithResultCounts(Builder $query): Builder
    {
        $counts = ['items', 'items as informed_items_count' => fn (Builder $q) => $q->where('result', '!=', TenderItemResult::Pending->value)];

        foreach (TenderItemResult::informed() as $result) {
            $counts["items as {$result->value}_items_count"] = fn (Builder $q) => $q->where('result', $result->value);
        }

        return $query->withCount($counts);
    }

    /**
     * P3: lost com ao menos um item e nenhum item diferente de challenged.
     */
    public function scopeChallenged(Builder $query): Builder
    {
        return $query->where($this->qualifyColumn('status'), TenderStatus::Lost->value)
            ->whereHas('items')
            ->whereDoesntHave('items', fn (Builder $q) => $q->where('result', '!=', TenderItemResult::Challenged->value));
    }

    /**
     * Fila (3.2): pendentes (sessão mais antiga primeiro), agendados (mais próxima primeiro),
     * depois os demais (mais recentes primeiro). Só constantes no SQL.
     */
    public function scopeQueueOrder(Builder $query): Builder
    {
        $status = $this->qualifyColumn('status');
        $session = $this->qualifyColumn('session_at');

        return $query
            ->orderByRaw("case {$status} when 'pending' then 0 when 'scheduled' then 1 else 2 end")
            ->orderByRaw("case when {$status} in ('pending', 'scheduled') then {$session} end asc")
            ->orderByDesc($session)
            ->orderBy($this->qualifyColumn('id'));
    }

    /**
     * Filtros da lista e do export (q, tab, public_body, period, from, to).
     *
     * @param  array<string, mixed>  $filters
     */
    public function scopeFilter(Builder $query, array $filters, Company $company, ?CarbonImmutable $now = null, bool $withPublicBodies = true): Builder
    {
        $term = trim((string) ($filters['q'] ?? ''));

        if ($term !== '') {
            $query->where(function (Builder $inner) use ($term, $withPublicBodies) {
                Search::apply($inner, ['number', 'uasg', 'object'], $term);

                // Sem "Ver" em Órgãos a busca não alcança nome do órgão (não vira oráculo).
                if ($withPublicBodies) {
                    $inner->orWhereIn('public_body_id', Search::apply(PublicBody::query()->select('id'), ['name'], $term));
                }
            });
        }

        if ($withPublicBodies && ! empty($filters['public_body'])) {
            $query->whereIn('public_body_id', PublicBody::query()->select('id')->where('uuid', $filters['public_body']));
        }

        match ($filters['tab'] ?? 'all') {
            'pending' => $query->where('status', TenderStatus::Pending->value),
            'scheduled' => $query->where('status', TenderStatus::Scheduled->value),
            'won' => $query->whereIn('status', [TenderStatus::Won->value, TenderStatus::PartiallyWon->value]),
            'lost' => $query->where('status', TenderStatus::Lost->value),
            'challenged' => $query->challenged(),
            default => null,
        };

        $this->applyPeriod($query, $filters, $company, $now ?? CarbonImmutable::now('UTC'));

        return $query;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function applyPeriod(Builder $query, array $filters, Company $company, CarbonImmutable $now): void
    {
        $today = CompanyClock::toLocal($now, $company)->startOfDay();

        switch ($filters['period'] ?? 'recent') {
            case 'all':
                return;
            case 'next7':
                $query->whereBetween('session_at', [CompanyClock::startOfDayUtc($today, $company), CompanyClock::endOfDayUtc($today->addDays(7), $company)]);

                return;
            case 'this_month':
                $query->whereBetween('session_at', [CompanyClock::startOfDayUtc($today->startOfMonth(), $company), CompanyClock::endOfDayUtc($today->endOfMonth(), $company)]);

                return;
            case 'custom':
                if (! empty($filters['from'])) {
                    $query->where('session_at', '>=', CompanyClock::startOfDayUtc($filters['from'], $company));
                }
                if (! empty($filters['to'])) {
                    $query->where('session_at', '<=', CompanyClock::endOfDayUtc($filters['to'], $company));
                }

                return;
            default:
                // P10: últimos 90 dias + futuras; pendentes sempre aparecem.
                $query->where(fn (Builder $q) => $q
                    ->where('session_at', '>=', CompanyClock::startOfDayUtc($today->subDays(90), $company))
                    ->orWhere('status', TenderStatus::Pending->value));
        }
    }
}
