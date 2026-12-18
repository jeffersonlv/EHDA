<?php

namespace App\Services\Dashboard;

use App\Enums\Module;
use App\Models\CommitmentNote;
use App\Models\Company;
use App\Models\InvoiceItem;
use App\Models\Purchase;
use App\Models\Tender;
use App\Models\User;
use App\Services\Permissions\PermissionResolver;
use App\Support\CompanyClock;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Análises de faturamento do painel (ADR-0022). Período = meses De/Até no fuso da empresa.
 *
 * Cada bloco exige o "Ver" da sua fonte; valores em R$ de venda exigem "Resultado e pós-venda"; valor de compra e
 * ranking de fornecedor por valor exigem "Margens e valores financeiros". Nenhum custo, frete, tributo ou margem sai
 * daqui sem essa permissão. Uma consulta por fonte; o agrupamento por mês é feito em PHP.
 */
class BillingAnalytics
{
    public const MAX_MONTHS = 24;

    public const DEFAULT_MONTHS = 6;

    public const RANK_LIMIT = 10;

    private const WON = ['won', 'partially_won'];

    private const DECIDED = ['won', 'partially_won', 'lost'];

    public function __construct(private readonly PermissionResolver $permissions) {}

    /**
     * @return array{
     *     months: list<array{key: string, label: string, cents: int, x: int, y: int, w: int, h: int, value: string}>,
     *     chartMax: int,
     *     kpis: list<array<string, mixed>>,
     *     orgs: list<array{name: string, count: int, share: int}>|null,
     *     suppliers: list<array{name: string, count: int, cents: int|null, value: string|null, share: int}>|null,
     *     supplierValue: bool,
     *     showOrgs: bool,
     *     showSuppliers: bool,
     *     showChart: bool,
     *     any: bool
     * }
     */
    public function for(User $user, CarbonImmutable $fromMonth, CarbonImmutable $toMonth): array
    {
        $company = $user->company;
        $from = $fromMonth->startOfMonth();
        $to = $toMonth->endOfMonth();
        $fromDate = $from->toDateString();
        $toDate = $to->toDateString();

        $see = fn (Module $module) => $this->permissions->allows($user, $module);
        $money = $see(Module::PostSale);
        $canOrgs = $see(Module::Tenders) && $see(Module::PublicBodies);
        $canSuppliers = $see(Module::PostSale) && $see(Module::Suppliers);
        $canSupplierValue = $canSuppliers && $see(Module::Financials);

        $months = $this->months($from, $to);
        $daily = $money ? $this->moneyByDay($fromDate, $toDate) : collect();
        $billed = $money ? $this->monthly($daily->where('kind', 'billed'), $months) : null;
        $committed = $money ? $this->monthly($daily->where('kind', 'committed'), $months) : null;

        $kpis = [];
        if ($money) {
            $billedTotal = array_sum(array_column($billed, 'cents'));
            $committedTotal = array_sum(array_column($committed, 'cents'));
            $kpis[] = $this->kpi('billed', __('dashboard.analytics.kpis.billed'), Money::format($billedTotal), __('dashboard.analytics.kpis.billed_caption'), __('dashboard.analytics.origin.billed'));
            $kpis[] = $this->kpi('committed', __('dashboard.analytics.kpis.committed'), Money::format($committedTotal), __('dashboard.analytics.kpis.committed_caption'), __('dashboard.analytics.origin.committed'));
            $kpis[] = $this->kpi('open', __('dashboard.analytics.kpis.open'), Money::format(max($committedTotal - $billedTotal, 0)), __('dashboard.analytics.kpis.open_caption'), __('dashboard.analytics.origin.open'));
        }

        $rates = $this->rates($from, $to, $company, $see(Module::Tenders), $money);

        if (isset($rates['win'])) {
            $win = $rates['win'];
            $kpis[] = $this->kpi('win', __('dashboard.analytics.kpis.win'), $win['decided'] === 0 ? '–' : $this->percent($win['won'], $win['decided']), __('dashboard.analytics.kpis.win_caption', ['won' => $win['won'], 'decided' => $win['decided']]), __('dashboard.analytics.origin.win'));
        }

        if (isset($rates['ontime'])) {
            $delivery = $rates['ontime'];
            $kpis[] = $this->kpi('ontime', __('dashboard.analytics.kpis.ontime'), $delivery['received'] === 0 ? '–' : $this->percent($delivery['on_time'], $delivery['received']), __('dashboard.analytics.kpis.ontime_caption', ['on_time' => $delivery['on_time'], 'received' => $delivery['received']]), __('dashboard.analytics.origin.ontime'));
        }

        $orgs = $canOrgs ? $this->orgRanking($from, $to, $company) : null;
        $suppliers = $canSuppliers ? $this->supplierRanking($fromDate, $toDate, $canSupplierValue) : null;

        return [
            'months' => $billed === null ? [] : $this->bars($billed),
            'chartMax' => $billed === null ? 0 : max(array_column($billed, 'cents')),
            'kpis' => $kpis,
            'orgs' => $orgs,
            'suppliers' => $suppliers,
            'supplierValue' => $canSupplierValue,
            'showOrgs' => $canOrgs,
            'showSuppliers' => $canSuppliers,
            'showChart' => $money,
            'any' => $kpis !== [] || $orgs !== null || $suppliers !== null,
        ];
    }

    /**
     * Período a partir de dois meses AAAA-MM. Inválido = padrão (últimos 6 meses até o mês corrente da empresa).
     * Intervalo invertido é trocado; mais de 24 meses é cortado no início.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function range(?string $de, ?string $ate, Company $company): array
    {
        $today = $company->today()->startOfMonth();
        $to = self::parseMonth($ate) ?? $today;
        $from = self::parseMonth($de) ?? $to->subMonths(self::DEFAULT_MONTHS - 1);

        if ($from->greaterThan($to)) {
            [$from, $to] = [$to, $from];
        }

        if ($from->diffInMonths($to) >= self::MAX_MONTHS) {
            $from = $to->subMonths(self::MAX_MONTHS - 1);
        }

        return [$from, $to];
    }

    private static function parseMonth(?string $value): ?CarbonImmutable
    {
        if ($value === null || preg_match('/^(20\d{2})-(0[1-9]|1[0-2])$/', $value) !== 1) {
            return null;
        }

        return CarbonImmutable::createFromFormat('Y-m-d', $value.'-01', 'America/Sao_Paulo')->startOfDay();
    }

    /**
     * Geometria das barras num viewBox de 600 × 200 (ADR-0022: o gráfico é SVG do servidor, sem biblioteca).
     *
     * @param  list<array{key: string, cents: int}>  $months
     * @return list<array{key: string, label: string, cents: int, x: int, y: int, w: int, h: int, value: string}>
     */
    private function bars(array $months): array
    {
        $count = max(count($months), 1);
        $slot = 600 / $count;
        $width = (int) round($slot * 0.6);
        $max = max(array_column($months, 'cents')) ?: 1;
        $plot = 170;

        return array_map(function (array $m, int $i) use ($slot, $width, $max, $plot) {
            $h = (int) round($plot * $m['cents'] / $max);

            return $m + [
                'label' => $this->label($m['key']),
                'x' => (int) round($i * $slot + ($slot - $width) / 2),
                'y' => $plot - $h,
                'w' => $width,
                'h' => $h,
                'value' => Money::format($m['cents']),
            ];
        }, $months, array_keys($months));
    }

    /**
     * @return list<string> chaves AAAA-MM de cada mês do intervalo
     */
    private function months(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $keys = [];

        for ($cursor = $from; $cursor->lessThanOrEqualTo($to); $cursor = $cursor->addMonth()) {
            $keys[] = $cursor->format('Y-m');
        }

        return $keys;
    }

    /**
     * Soma os valores por dia (já agrupados no banco) e devolve um total em centavos por mês do intervalo.
     *
     * @param  iterable<object>  $rows
     * @param  list<string>  $months
     * @return list<array{key: string, cents: int}>
     */
    private function monthly(iterable $rows, array $months): array
    {
        $totals = array_fill_keys($months, 0);

        foreach ($rows as $row) {
            $key = substr((string) $row->day, 0, 7);

            if (array_key_exists($key, $totals)) {
                $totals[$key] += self::cents($row->total);
            }
        }

        return array_map(fn (string $key) => ['key' => $key, 'cents' => $totals[$key]], $months);
    }

    /**
     * Faturado (itens das NFs) e empenhado por dia de emissão, numa só consulta (UNION ALL). ADR-0022.
     */
    private function moneyByDay(string $from, string $to): Collection
    {
        $billed = InvoiceItem::query()
            ->join('invoices', fn ($join) => $join->on('invoices.id', '=', 'invoice_items.invoice_id')->on('invoices.company_id', '=', 'invoice_items.company_id'))
            ->whereBetween('invoices.issued_at', [$from, $to])
            ->groupBy('invoices.issued_at')
            ->selectRaw("'billed' as kind, invoices.issued_at as day, sum(invoice_items.amount) as total");

        $committed = CommitmentNote::query()
            ->whereBetween('issued_at', [$from, $to])
            ->groupBy('issued_at')
            ->selectRaw("'committed' as kind, issued_at as day, sum(amount) as total");

        return collect($billed->unionAll($committed->toBase())->get());
    }

    /**
     * Aproveitamento (editais) e entregas no prazo (compras) em uma consulta cada, juntas num UNION ALL. ADR-0022.
     *
     * @return array{win?: array{won: int, decided: int}, ontime?: array{on_time: int, received: int}}
     */
    private function rates(CarbonImmutable $from, CarbonImmutable $to, Company $company, bool $withTenders, bool $withPostSale): array
    {
        if (! $withTenders && ! $withPostSale) {
            return [];
        }

        $start = CompanyClock::startOfDayUtc($from->toDateString(), $company);
        $end = CompanyClock::endOfDayUtc($to->toDateString(), $company);
        $won = "'".implode("','", self::WON)."'";
        $decided = "'".implode("','", self::DECIDED)."'";

        $parts = [];
        if ($withTenders) {
            $parts[] = Tender::query()
                ->whereBetween('session_at', [$start, $end])
                ->selectRaw("'win' as kind, sum(case when status in ({$won}) then 1 else 0 end) as a, sum(case when status in ({$decided}) then 1 else 0 end) as b")
                ->toBase();
        }
        if ($withPostSale) {
            $parts[] = Purchase::query()
                ->whereBetween('purchased_at', [$from->toDateString(), $to->toDateString()])
                ->selectRaw("'ontime' as kind, sum(case when received_at is not null then 1 else 0 end) as a, sum(case when received_at is not null and delivery_due_at is not null and received_at <= delivery_due_at then 1 else 0 end) as b")
                ->toBase();
        }

        $query = array_shift($parts);
        foreach ($parts as $part) {
            $query->unionAll($part);
        }

        $result = [];
        foreach ($query->get() as $row) {
            $result[$row->kind] = $row->kind === 'win'
                ? ['won' => (int) $row->a, 'decided' => (int) $row->b]
                : ['on_time' => (int) $row->a, 'received' => (int) $row->b];
        }

        return $result;
    }

    /**
     * Editais com sessão no período, por órgão: conta todos, inclusive os pendentes (ADR-0022: participação).
     * O total de editais do período vem numa window function da mesma consulta, sem consulta extra.
     *
     * @return list<array{name: string, count: int, share: int}>
     */
    private function orgRanking(CarbonImmutable $from, CarbonImmutable $to, Company $company): array
    {
        $start = CompanyClock::startOfDayUtc($from->toDateString(), $company);
        $end = CompanyClock::endOfDayUtc($to->toDateString(), $company);

        $rows = Tender::query()
            ->join('public_bodies', fn ($join) => $join->on('public_bodies.id', '=', 'tenders.public_body_id')->on('public_bodies.company_id', '=', 'tenders.company_id'))
            ->whereBetween('tenders.session_at', [$start, $end])
            ->groupBy('public_bodies.id', 'public_bodies.name')
            ->selectRaw('public_bodies.name as name, count(*) as total, sum(count(*)) over () as grand')
            ->orderByDesc('total')->orderBy('public_bodies.name')
            ->limit(self::RANK_LIMIT)
            ->get();

        return $rows->map(fn ($row) => [
            'name' => (string) $row->name,
            'count' => (int) $row->total,
            'share' => $this->percentInt((int) $row->total, (int) $row->grand),
        ])->values()->all();
    }

    /**
     * Compras do período por fornecedor. Valor (preço × quantidade + frete) só com "Margens"; sem ele, quantidade.
     *
     * @return list<array{name: string, count: int, cents: int|null, value: string|null, share: int}>
     */
    private function supplierRanking(string $from, string $to, bool $withValue): array
    {
        $value = 'sum(purchases.unit_cost * commitment_note_items.quantity + purchases.freight)';

        $rows = Purchase::query()
            ->join('commitment_note_items', fn ($join) => $join->on('commitment_note_items.id', '=', 'purchases.commitment_note_item_id')->on('commitment_note_items.company_id', '=', 'purchases.company_id'))
            ->join('suppliers', fn ($join) => $join->on('suppliers.id', '=', 'purchases.supplier_id')->on('suppliers.company_id', '=', 'purchases.company_id'))
            ->whereBetween('purchases.purchased_at', [$from, $to])
            ->groupBy('suppliers.id', 'suppliers.name')
            ->selectRaw('suppliers.name as name, count(*) as purchases_count, '.$value.' as value')
            ->orderByRaw($withValue ? $value.' desc' : 'count(*) desc')
            ->orderBy('suppliers.name')
            ->limit(self::RANK_LIMIT)
            ->get();

        $totalCount = (int) $rows->sum('purchases_count');
        $totalCents = $withValue ? (int) $rows->sum(fn ($row) => self::cents($row->value)) : 0;

        return $rows->map(function ($row) use ($withValue, $totalCount, $totalCents) {
            $cents = $withValue ? self::cents($row->value) : null;

            return [
                'name' => (string) $row->name,
                'count' => (int) $row->purchases_count,
                'cents' => $cents,
                'value' => $cents === null ? null : Money::format($cents),
                'share' => $withValue ? $this->percentInt((int) $cents, $totalCents) : $this->percentInt((int) $row->purchases_count, $totalCount),
            ];
        })->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function kpi(string $key, string $label, string $value, string $caption, string $origin): array
    {
        return compact('key', 'label', 'value', 'caption', 'origin');
    }

    /**
     * Valor vindo do banco (decimal ou float) em centavos, sem erro de arredondamento binário.
     */
    private static function cents(mixed $value): int
    {
        return Money::toCents(number_format((float) $value, 2, '.', ''));
    }

    private function percent(int $part, int $whole): string
    {
        return $this->percentInt($part, $whole).'%';
    }

    private function percentInt(int $part, int $whole): int
    {
        return $whole <= 0 ? 0 : (int) round($part * 100 / $whole);
    }

    private function label(string $key): string
    {
        return CarbonImmutable::createFromFormat('Y-m-d', $key.'-01', 'America/Sao_Paulo')->translatedFormat('M/y');
    }
}
