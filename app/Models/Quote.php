<?php

namespace App\Models;

use App\Enums\QuoteStatus;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUuid;
use App\Models\Contracts\GuardsDeletion;
use App\Support\Money;
use App\Support\Search;
use Carbon\CarbonImmutable;
use Database\Factories\QuoteFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Orçamento (M3, ADR-0008): solicitação + devolutiva do fornecedor na mesma linha.
 *
 * Só target_*, reference_quantity, unit, requested_at e os campos da resposta (price,
 * lead_time_days, freight, tax_pct, answered_at, valid_until) são mass-assignable. Número,
 * vínculos, status, autores, response_days e anexo só os serviços gravam.
 */
class Quote extends Model implements GuardsDeletion
{
    /** @use HasFactory<QuoteFactory> */
    use Auditable, BelongsToCompany, HasFactory, HasPublicUuid, SoftDeletes;

    public const TABS = ['all', 'awaiting', 'answered'];

    public const PERIODS = ['30', '90', 'all', 'custom'];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'requested_at', 'reference_quantity', 'unit', 'target_price', 'target_lead_time_days', 'target_freight',
        'price', 'lead_time_days', 'freight', 'tax_pct', 'answered_at', 'valid_until',
    ];

    /**
     * O caminho do arquivo tem auditoria própria (quotes.attachment_*), sem path.
     *
     * @var list<string>
     */
    protected array $auditIgnored = ['datasheet_path'];

    protected function casts(): array
    {
        return [
            'status' => QuoteStatus::class,
            'requested_at' => 'immutable_date',
            'answered_at' => 'immutable_date',
            'valid_until' => 'immutable_date',
            'reference_quantity' => 'decimal:3',
            'target_price' => 'decimal:2',
            'target_freight' => 'decimal:2',
            'price' => 'decimal:2',
            'freight' => 'decimal:2',
            'tax_pct' => 'decimal:2',
            'number' => 'integer',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(SupplierContact::class, 'contact_id');
    }

    public function tenderItem(): BelongsTo
    {
        return $this->belongsTo(TenderItem::class);
    }

    public function priceSimulations(): HasMany
    {
        return $this->hasMany(PriceSimulation::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function answerer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'answered_by');
    }

    public static function formatCode(int $number): string
    {
        return 'ORC-'.str_pad((string) $number, 4, '0', STR_PAD_LEFT);
    }

    public function code(): string
    {
        return self::formatCode((int) $this->number);
    }

    public function isAnswered(): bool
    {
        return $this->status === QuoteStatus::Answered;
    }

    public function hasAttachment(): bool
    {
        return $this->datasheet_path !== null && $this->datasheet_path !== '';
    }

    /**
     * Dias de espera (só aguardando): hoje local − data da solicitação.
     */
    public function waitingDays(Company $company): ?int
    {
        if ($this->isAnswered()) {
            return null;
        }

        return max(0, (int) CarbonImmutable::parse($this->requested_at->toDateString())
            ->diffInDays(CarbonImmutable::parse($company->today()->toDateString())));
    }

    /**
     * preço × quantidade + frete, em centavos; null sem preço, sem frete informado ou em estouro (D7).
     */
    public function totalCostCents(string $quantity): ?int
    {
        if ($this->price === null || $this->freight === null) {
            return null;
        }

        $subtotal = Money::multiply(Money::toCents((string) $this->price), $quantity);

        return $subtotal === null ? null : Money::add($subtotal, Money::toCents((string) $this->freight));
    }

    /**
     * M4 (P7): simulação salva bloqueia (histórico não se apaga); o M5b acrescenta a compra.
     */
    public function deletionBlockers(): array
    {
        $simulations = $this->priceSimulations()->count();
        $blockers = $simulations > 0 ? [trans_choice('price_simulations.blockers.used', $simulations, ['count' => $simulations])] : [];

        // M5b (2.9): compra que usa o orçamento bloqueia.
        $purchases = Purchase::query()->where('quote_id', $this->getKey())->count();

        return $purchases > 0 ? [...$blockers, trans_choice('post_sale.blockers.purchases', $purchases, ['count' => $purchases])] : $blockers;
    }

    /**
     * Aguardando primeiro; depois mais recentes (data da solicitação, número).
     */
    public function scopeListOrder(Builder $query): Builder
    {
        return $query
            ->orderByRaw("case {$this->qualifyColumn('status')} when 'awaiting' then 0 else 1 end")
            ->orderByDesc($this->qualifyColumn('requested_at'))
            ->orderByDesc($this->qualifyColumn('number'));
    }

    /**
     * Filtros da lista e do CSV: q, tab, product, supplier, tender, period, from, to. Sem "Ver"
     * em Editais ($withTenders false) o filtro de edital é ignorado (regra do M1, SEC1-01).
     *
     * @param  array<string, mixed>  $filters
     */
    public function scopeFilter(Builder $query, array $filters, Company $company, bool $withTenders = true, bool $applyTab = true): Builder
    {
        // Seleção feita na lista (exportar só os marcados): só linhas da empresa, pelo UUID público.
        if (! empty($filters['ids'])) {
            $query->whereIn('uuid', $filters['ids']);
        }

        $term = trim((string) ($filters['q'] ?? ''));

        if ($term !== '') {
            $query->where(function (Builder $inner) use ($term) {
                $inner->whereIn('product_id', Search::apply(Product::query()->select('id'), ['name'], $term))
                    ->orWhereIn('supplier_id', Search::apply(Supplier::query()->select('id'), ['name'], $term));

                if (preg_match('/^(?:orc-?)?0*(\d{1,9})$/i', $term, $m) === 1) {
                    $inner->orWhere($this->qualifyColumn('number'), (int) $m[1]);
                }
            });
        }

        if (! empty($filters['product'])) {
            $query->whereIn('product_id', Product::query()->select('id')->where('uuid', $filters['product']));
        }

        if (! empty($filters['supplier'])) {
            $query->whereIn('supplier_id', Supplier::query()->select('id')->where('uuid', $filters['supplier']));
        }

        if ($withTenders && ! empty($filters['tender'])) {
            $query->whereIn('tender_item_id', TenderItem::query()->select('id')
                ->whereIn('tender_id', Tender::query()->select('id')->where('uuid', $filters['tender'])));
        }

        if ($applyTab && ! empty($filters['tab']) && $filters['tab'] !== 'all') {
            $query->where($this->qualifyColumn('status'), $filters['tab']);
        }

        $this->applyPeriod($query, $filters, $company);

        return $query;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function applyPeriod(Builder $query, array $filters, Company $company): void
    {
        $column = $this->qualifyColumn('requested_at');
        $period = $filters['period'] ?? '30';

        switch ($period) {
            case 'all':
                return;
            case 'custom':
                if (! empty($filters['from'])) {
                    $query->whereDate($column, '>=', $filters['from']);
                }
                if (! empty($filters['to'])) {
                    $query->whereDate($column, '<=', $filters['to']);
                }

                return;
            default:
                // D8: aguardando sempre incluídos, mesmo mais antigos que o período.
                $days = $period === '90' ? 90 : 30;
                $since = $company->today()->subDays($days)->toDateString();
                $query->where(fn (Builder $q) => $q
                    ->where($column, '>=', $since)
                    ->orWhere($this->qualifyColumn('status'), QuoteStatus::Awaiting->value));
        }
    }
}
