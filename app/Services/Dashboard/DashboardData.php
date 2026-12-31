<?php

namespace App\Services\Dashboard;

use App\Enums\Module;
use App\Enums\QuoteStatus;
use App\Enums\TenderStatus;
use App\Models\CommitmentNote;
use App\Models\Document;
use App\Models\Purchase;
use App\Models\Quote;
use App\Models\Tender;
use App\Models\User;
use App\Services\Permissions\PermissionResolver;
use App\Support\CompanyClock;
use App\Support\Money;
use App\Support\NavigationBadges;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Dados do painel (M6a, plano 2). Uma consulta por fonte (editais, orçamentos, documentos, empenhos, compras): as
 * linhas (limit) trazem os totais pela função de janela (count/sum over ()), então o número de consultas não cresce
 * com os dados. Tudo pelo escopo global da empresa; datas pelo fuso da empresa (Company::today()).
 *
 * Regras de visibilidade: sem "Ver" na fonte o cartão (e os alertas dela) não existem, nem como número. Valor em R$
 * só no cartão de empenhos (venda). Nenhum custo, frete, tributo ou margem é lido aqui, nem para quem vê "Margens".
 */
class DashboardData
{
    public const SESSION_DAYS = 7;

    public const QUOTE_STALE_DAYS = 7;

    public const ALERT_LIMIT = 10;

    /** REV7-07: nenhum tipo de alerta ocupa mais de 3 das 10 vagas. */
    public const PER_KIND = 3;

    private const ROWS = 5;

    public function __construct(private readonly PermissionResolver $permissions, private readonly NavigationBadges $badges) {}

    /**
     * @param  list<string>|null  $onlyKinds  só estes tipos de alerta (null = todos)
     * @param  CarbonImmutable|null  $commitmentsMonth  qualquer dia do mês dos empenhos (null = mês corrente da empresa)
     * @return array{today: CarbonImmutable, cards: list<array<string, mixed>>, alerts: list<array<string, mixed>>}
     */
    public function for(User $user, ?array $onlyKinds = null, ?CarbonImmutable $commitmentsMonth = null, bool $limitPerKind = true): array
    {
        $company = $user->company;
        $today = $company->today();
        $see = fn (Module $module) => $this->permissions->allows($user, $module);
        $tenders = $see(Module::Tenders);
        $postSale = $tenders && $see(Module::PostSale);

        $cards = [];
        $alerts = collect();

        if ($tenders) {
            [$sessions, $pending, $rows] = $this->tenders($user, $today, $see(Module::PublicBodies));
            $cards[] = $sessions;
            $cards[] = $pending;
            $cards[] = $this->tenderIntake($today);
            $alerts = $alerts->concat($rows);
        }

        if ($see(Module::Quotes)) {
            [$card, $rows] = $this->quotes($user, $today, $see(Module::Products), $see(Module::Suppliers));
            $cards[] = $card;
            $alerts = $alerts->concat($rows);
        }

        if ($see(Module::Documents)) {
            [$card, $rows] = $this->documents($user, $today);
            $cards[] = $card;
            $alerts = $alerts->concat($rows);
        }

        if ($postSale) {
            $cards[] = $this->commitments($commitmentsMonth ?? $today);
            [$card, $rows] = $this->purchases($today);
            $cards[] = $card;
            $alerts = $alerts->concat($rows);
        }

        // REV12-05: o filtro por tipo (resumo por e-mail) vale ANTES dos limites, para tipos desligados não ocuparem vagas.
        if ($onlyKinds !== null) {
            $alerts = $alerts->filter(fn (array $alert) => in_array($alert['kind'], $onlyKinds, true));
        }

        $alerts = $alerts->sortBy([['rank', 'asc'], ['date', 'asc']])->groupBy('kind')->flatMap(fn ($group) => $limitPerKind ? $group->take(self::PER_KIND) : $group)
            ->sortBy([['rank', 'asc'], ['date', 'asc']])->take(self::ALERT_LIMIT)->values()->all();

        return ['today' => $today, 'cards' => $cards, 'alerts' => $alerts];
    }

    /**
     * Cartões "Sessões nos próximos 7 dias" e "Aguardando resultado" + alertas, numa consulta. A janela das sessões é a
     * do filtro "próximos 7 dias" da lista de editais (hoje até o fim do dia hoje+7, no fuso da empresa).
     *
     * @return array{0: array<string, mixed>, 1: array<string, mixed>, 2: Collection<int, array<string, mixed>>}
     */
    private function tenders(User $user, CarbonImmutable $today, bool $withPublicBodies): array
    {
        $company = $user->company;
        $from = CompanyClock::startOfDayUtc($today, $company);
        $to = CompanyClock::endOfDayUtc($today->addDays(self::SESSION_DAYS), $company);
        $pending = TenderStatus::Pending->value;
        $scheduled = TenderStatus::Scheduled->value;
        $inWindow = "(status = '{$scheduled}' and session_at >= ? and session_at <= ?)";

        // REV7-07: até 3 pendentes e 3 sessões na mesma consulta (row_number por tipo), para nenhum tipo esconder o outro.
        $inner = Tender::query()
            ->select(['uuid', 'number', 'status', 'session_at'])
            ->selectRaw("sum(case when status = '{$pending}' then 1 else 0 end) over () as pending_total")
            ->selectRaw("sum(case when {$inWindow} then 1 else 0 end) over () as sessions_total", [$from, $to])
            ->selectRaw("min(case when {$inWindow} then session_at end) over () as next_session_at", [$from, $to])
            ->selectRaw("row_number() over (partition by case when status = '{$pending}' then 0 else 1 end order by session_at) as kind_rank")
            ->when($withPublicBodies, fn (Builder $q) => $q->selectSub(
                fn ($sub) => $sub->from('public_bodies')->select('name')->whereColumn('public_bodies.id', 'tenders.public_body_id'), 'public_body_name'))
            ->where(fn (Builder $q) => $q->where('status', $pending)->orWhereRaw($inWindow, [$from, $to]));

        $rows = DB::query()->fromSub($inner, 't')->where('kind_rank', '<=', self::PER_KIND)
            ->orderByRaw("case when status = '{$pending}' then 0 else 1 end")->orderBy('session_at')
            ->get();

        $first = $rows->first();
        $pendingTotal = (int) ($first?->pending_total ?? 0);
        $sessionsTotal = (int) ($first?->sessions_total ?? 0);
        $next = $first?->next_session_at === null ? null : CompanyClock::toLocal(CarbonImmutable::parse($first->next_session_at, 'UTC'), $company);
        $this->badges->remember('tenders.pending', $pendingTotal);

        $sessionsCard = [
            'key' => 'sessions', 'label' => __('dashboard.cards.sessions'), 'value' => $sessionsTotal, 'tone' => 'neutral',
            'hint' => $next === null ? __('dashboard.cards.sessions_none') : __('dashboard.cards.sessions_next', ['date' => $next->format('d/m'), 'time' => $next->format('H:i')]),
            'href' => route('tenders.index', ['tab' => 'scheduled', 'period' => 'next7']),
        ];
        $pendingCard = [
            'key' => 'pending', 'label' => __('dashboard.cards.pending'), 'value' => $pendingTotal, 'tone' => $pendingTotal > 0 ? 'warning' : 'neutral',
            'hint' => __('dashboard.cards.pending_hint'),
            'href' => route('tenders.index', ['tab' => 'pending']),
        ];

        $alerts = $rows->map(function (object $tender) use ($company, $today) {
            $local = CompanyClock::toLocal(CarbonImmutable::parse($tender->session_at, 'UTC'), $company);
            $organ = $tender->public_body_name ?? null;

            if ($tender->status === TenderStatus::Pending->value) {
                $days = max(0, (int) $local->startOfDay()->diffInDays($today));

                return $this->alert(0, $local, 'pending', __('dashboard.alerts.pending.title', ['number' => $tender->number]), $this->join([$organ, $days === 0 ? __('dashboard.when.today') : trans_choice('dashboard.when.days_ago', $days, ['count' => $days])]), route('tenders.show', $tender->uuid), __('dashboard.alerts.pending.tag'), 'warning');
            }

            return $this->alert($local->toDateString() === $today->toDateString() ? 1 : 2, $local, 'session', __('dashboard.alerts.session.title', ['number' => $tender->number]), $this->join([$organ, __('dashboard.alerts.session.at', ['date' => $local->format('d/m'), 'time' => $local->format('H:i')])]), route('tenders.show', $tender->uuid), __('dashboard.alerts.session.tag'), 'neutral');
        });

        return [$sessionsCard, $pendingCard, $alerts];
    }

    /**
     * @return array{0: array<string, mixed>, 1: Collection<int, array<string, mixed>>}
     */
    private function quotes(User $user, CarbonImmutable $today, bool $withProducts, bool $withSuppliers): array
    {
        // Colunas "date": limites abertos (< dia seguinte), iguais em MySQL e SQLite. Parado há mais de 7 dias = solicitado até hoje-7.
        $stale = $today->subDays(self::QUOTE_STALE_DAYS - 1)->toDateString();

        $rows = Quote::query()
            ->select(['uuid', 'number', 'requested_at'])
            ->selectRaw('count(*) over () as total')
            ->selectRaw('sum(case when requested_at < ? then 1 else 0 end) over () as stale_total', [$stale])
            ->when($withProducts, fn (Builder $q) => $q->selectSub(fn ($sub) => $sub->from('products')->select('name')->whereColumn('products.id', 'quotes.product_id'), 'product_name'))
            ->when($withSuppliers, fn (Builder $q) => $q->selectSub(fn ($sub) => $sub->from('suppliers')->select('name')->whereColumn('suppliers.id', 'quotes.supplier_id'), 'supplier_name'))
            ->where('status', QuoteStatus::Awaiting->value)
            ->orderBy('requested_at')->orderBy('number')
            ->limit(self::ROWS)
            ->get();

        $total = (int) ($rows->first()?->total ?? 0);
        $staleTotal = (int) ($rows->first()?->stale_total ?? 0);
        $this->badges->remember('quotes.awaiting', $total);

        $card = [
            'key' => 'quotes', 'label' => __('dashboard.cards.quotes'), 'value' => $total, 'tone' => $staleTotal > 0 ? 'warning' : 'neutral',
            'hint' => $staleTotal > 0 ? trans_choice('dashboard.cards.quotes_stale', $staleTotal, ['count' => $staleTotal, 'days' => self::QUOTE_STALE_DAYS]) : __('dashboard.cards.quotes_ok'),
            'href' => route('quotes.index', ['tab' => 'awaiting']),
            'trend' => $this->quoteTrend($today),
        ];

        $alerts = $rows->filter(fn (Quote $q) => $q->requested_at->toDateString() < $stale)->map(function (Quote $quote) use ($today) {
            $days = (int) $quote->requested_at->startOfDay()->diffInDays($today);

            return $this->alert(0, $quote->requested_at->toImmutable(), 'quote', __('dashboard.alerts.quote.title', ['code' => $quote->code()]), $this->join([$quote->getAttributes()['product_name'] ?? null, $quote->getAttributes()['supplier_name'] ?? null, trans_choice('dashboard.when.waiting_days', $days, ['count' => $days])]), route('quotes.show', $quote->uuid), __('dashboard.alerts.quote.tag'), 'warning');
        });

        return [$card, $alerts->values()];
    }

    /**
     * Tendência das solicitações de orçamento nos últimos 14 dias: pontos do sparkline (SVG, viewBox 84x28)
     * e variação da última semana (7 dias) contra a anterior. Só contagens; a empresa vem do escopo do model.
     *
     * @return array{polyline: string, current: int, previous: int, change: ?int}
     */
    private function quoteTrend(CarbonImmutable $today): array
    {
        return $this->dailyTrend(Quote::query(), 'requested_at', $today);
    }

    /**
     * Tendência diária de um model da empresa (coluna de data): sparkline de 14 dias e variação semanal.
     *
     * @return array{polyline: string, current: int, previous: int, change: ?int}
     */
    private function dailyTrend(Builder $query, string $column, CarbonImmutable $today): array
    {
        $days = 14;
        $from = $today->subDays($days - 1)->toDateString();

        $counts = $query
            ->where($column, '>=', $from)
            ->where($column, '<', $today->addDay()->toDateString())
            ->selectRaw("DATE({$column}) as day, count(*) as total")
            ->groupBy('day')
            ->get()
            ->mapWithKeys(fn ($row) => [substr((string) $row->day, 0, 10) => (int) $row->total]);

        $values = [];
        for ($i = 0; $i < $days; $i++) {
            $values[] = $counts[$today->subDays($days - 1 - $i)->toDateString()] ?? 0;
        }

        $max = max(1, ...$values);
        $points = [];
        foreach ($values as $i => $value) {
            $x = round($i * 84 / ($days - 1), 1);
            $y = round(26 - ($value / $max) * 24, 1);
            $points[] = $x.','.$y;
        }

        $previous = array_sum(array_slice($values, 0, 7));
        $current = array_sum(array_slice($values, 7));

        return [
            'polyline' => implode(' ', $points),
            'current' => $current,
            'previous' => $previous,
            'change' => $previous > 0 ? (int) round(($current - $previous) / $previous * 100) : null,
        ];
    }

    /**
     * Editais cadastrados na última semana (contagem) com a tendência de 14 dias. Só contagem; empresa pelo escopo do model.
     *
     * @return array<string, mixed>
     */
    private function tenderIntake(CarbonImmutable $today): array
    {
        $trend = $this->dailyTrend(Tender::query(), 'created_at', $today);

        return [
            'key' => 'tenders_created', 'label' => __('dashboard.cards.tenders_created'), 'value' => $trend['current'], 'tone' => 'neutral',
            'hint' => __('dashboard.cards.tenders_created_hint'), 'href' => route('tenders.index'), 'trend' => $trend,
        ];
    }

    /**
     * Só documentos gerais (os mesmos do contador do menu, para os números baterem).
     *
     * @return array{0: array<string, mixed>, 1: Collection<int, array<string, mixed>>}
     */
    private function documents(User $user, CarbonImmutable $today): array
    {
        $rows = Document::query()
            ->general()->needsAttention($user->company)
            ->select(['uuid', 'name', 'valid_until'])
            ->selectRaw('count(*) over () as total')
            ->selectRaw('sum(case when valid_until < ? then 1 else 0 end) over () as expired_total', [$today->toDateString()])
            ->orderBy('valid_until')->orderBy('name')
            ->limit(self::ROWS)
            ->get();

        $total = (int) ($rows->first()?->total ?? 0);
        $expired = (int) ($rows->first()?->expired_total ?? 0);
        $this->badges->remember('documents.alerts', $total);

        $card = [
            'key' => 'documents', 'label' => __('dashboard.cards.documents', ['days' => $user->company->documentAlertDays()]), 'value' => $total,
            'tone' => $expired > 0 ? 'danger' : ($total > 0 ? 'warning' : 'neutral'),
            'hint' => $expired > 0 ? trans_choice('dashboard.cards.documents_expired', $expired, ['count' => $expired]) : __('dashboard.cards.documents_ok'),
            'href' => route('documents.index'),
        ];

        $alerts = $rows->map(function (Document $document) use ($today) {
            // REV7-01: datas comparadas como datas do fuso da empresa (nunca instantes).
            $until = $document->valid_until->toImmutable();
            $expired = $until->toDateString() < $today->toDateString();
            $isToday = $until->toDateString() === $today->toDateString();

            return $this->alert($expired ? 0 : ($isToday ? 1 : 2), $until, 'document', $document->name, __($expired ? 'dashboard.alerts.document.expired' : ($isToday ? 'dashboard.alerts.document.today' : 'dashboard.alerts.document.expiring'), ['date' => $until->format('d/m/Y')]), route('documents.edit', $document->uuid), __('dashboard.alerts.document.tag'), $expired ? 'danger' : 'warning');
        });

        return [$card, $alerts];
    }

    /**
     * Empenhos do mês escolhido: quantidade e soma do valor de VENDA (único valor em R$ do painel) + os 3 mais recentes.
     *
     * @return array<string, mixed>
     */
    private function commitments(CarbonImmutable $month): array
    {
        $start = $month->startOfMonth();

        $rows = CommitmentNote::query()
            ->join('tenders', fn ($join) => $join->on('tenders.id', '=', 'commitment_notes.tender_id')->on('tenders.company_id', '=', 'commitment_notes.company_id'))
            ->select(['commitment_notes.uuid', 'commitment_notes.number', 'commitment_notes.issued_at', 'tenders.uuid as tender_uuid', 'tenders.number as tender_number'])
            ->selectRaw('count(*) over () as total')
            ->selectRaw('sum(cast(round(commitment_notes.amount * 100) as signed)) over () as amount_cents')
            ->where('commitment_notes.issued_at', '>=', $start->toDateString())->where('commitment_notes.issued_at', '<', $start->addMonth()->toDateString())
            ->orderByDesc('commitment_notes.issued_at')->orderByDesc('commitment_notes.id')
            ->limit(3)
            ->get();

        $total = (int) ($rows->first()?->total ?? 0);

        return [
            'key' => 'commitments', 'label' => __('dashboard.cards.commitments'), 'value' => $total, 'tone' => 'neutral',
            'money' => $total === 0 ? null : Money::format((int) $rows->first()->amount_cents),
            'hint' => $total === 0 ? __('dashboard.cards.commitments_none') : null,
            'href' => null,
            'items' => $rows->map(fn ($row) => [
                'label' => $row->tender_number.' · '.$row->number,
                'detail' => CarbonImmutable::parse($row->issued_at)->format('d/m'),
                'href' => route('tenders.post-sale.show', $row->tender_uuid),
            ])->all(),
        ];
    }

    /**
     * Entregas das compras ainda não recebidas: só contagem e datas, nunca valor.
     *
     * @return array{0: array<string, mixed>, 1: Collection<int, array<string, mixed>>}
     */
    private function purchases(CarbonImmutable $today): array
    {
        $now = $today->toDateString();
        $limit = $today->addDays(self::SESSION_DAYS + 1)->toDateString();

        $rows = Purchase::query()
            ->join('commitment_note_items', fn ($join) => $join->on('commitment_note_items.id', '=', 'purchases.commitment_note_item_id')->on('commitment_note_items.company_id', '=', 'purchases.company_id'))
            ->join('commitment_notes', fn ($join) => $join->on('commitment_notes.id', '=', 'commitment_note_items.commitment_note_id')->on('commitment_notes.company_id', '=', 'purchases.company_id'))
            ->join('tenders', fn ($join) => $join->on('tenders.id', '=', 'commitment_notes.tender_id')->on('tenders.company_id', '=', 'purchases.company_id'))
            ->join('tender_items', fn ($join) => $join->on('tender_items.id', '=', 'commitment_note_items.tender_item_id')->on('tender_items.company_id', '=', 'purchases.company_id'))
            ->select(['purchases.delivery_due_at', 'tenders.uuid as tender_uuid', 'tenders.number as tender_number', 'tender_items.number as item_number'])
            ->selectRaw('sum(case when purchases.delivery_due_at < ? then 1 else 0 end) over () as late_total', [$now])
            ->selectRaw('sum(case when purchases.delivery_due_at >= ? then 1 else 0 end) over () as upcoming_total', [$now])
            ->whereNull('purchases.received_at')->whereNotNull('purchases.delivery_due_at')->where('purchases.delivery_due_at', '<', $limit)
            ->orderBy('purchases.delivery_due_at')->orderBy('purchases.id')
            ->limit(self::ROWS)
            ->get();

        $late = (int) ($rows->first()?->late_total ?? 0);
        $upcoming = (int) ($rows->first()?->upcoming_total ?? 0);

        $card = [
            'key' => 'purchases', 'label' => __('dashboard.cards.purchases'), 'value' => $late, 'tone' => $late > 0 ? 'danger' : 'neutral',
            'caption' => trans_choice('dashboard.cards.purchases_late', $late),
            'hint' => $upcoming > 0 ? trans_choice('dashboard.cards.purchases_upcoming', $upcoming, ['count' => $upcoming, 'days' => self::SESSION_DAYS]) : __('dashboard.cards.purchases_none'),
            'href' => null,
            'items' => $rows->take(3)->map(fn ($row) => [
                'label' => $row->tender_number.' · '.__('dashboard.item_n', ['number' => $row->item_number]),
                'detail' => CarbonImmutable::parse($row->delivery_due_at)->format('d/m'),
                'href' => route('tenders.post-sale.show', $row->tender_uuid),
            ])->all(),
        ];

        $alerts = $rows->map(function ($row) use ($today) {
            $due = CarbonImmutable::parse($row->delivery_due_at);
            $late = $due->toDateString() < $today->toDateString();
            $isToday = $due->toDateString() === $today->toDateString();

            return $this->alert($late ? 0 : ($isToday ? 1 : 2), $due, 'purchase', __($late ? 'dashboard.alerts.purchase.late' : ($isToday ? 'dashboard.alerts.purchase.today' : 'dashboard.alerts.purchase.upcoming'), ['number' => $row->tender_number, 'item' => $row->item_number]), __('dashboard.alerts.purchase.due', ['date' => $due->format('d/m/Y')]), route('tenders.post-sale.show', $row->tender_uuid), __('dashboard.alerts.purchase.tag'), $late ? 'danger' : 'neutral');
        });

        return [$card, $alerts];
    }

    /**
     * @return array<string, mixed>
     */
    private function alert(int $rank, CarbonImmutable $date, string $kind, string $title, string $detail, string $href, string $tag, string $tone): array
    {
        return compact('rank', 'date', 'kind', 'title', 'detail', 'href', 'tag', 'tone');
    }

    /**
     * @param  list<?string>  $parts
     */
    private function join(array $parts): string
    {
        return implode(' · ', array_filter($parts, fn ($part) => $part !== null && $part !== ''));
    }
}
