<?php

namespace App\Models;

use App\Enums\PriceVerdict;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUuid;
use App\Models\Contracts\GuardsDeletion;
use App\Support\Pricing\InvalidPriceInput;
use App\Support\Pricing\PriceCalculator;
use App\Support\Pricing\PriceInput;
use App\Support\Pricing\PriceOutOfRange;
use App\Support\Pricing\PriceResult;
use App\Support\Pricing\SimulationVisibility;
use App\Support\Search;
use Carbon\CarbonImmutable;
use Database\Factories\PriceSimulationFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Simulação da calculadora (M4, ADR-0007): um retrato dos valores digitados e dos resultados que o
 * SERVIDOR calculou. Só as entradas (title, cost, freight, tax_pct, margin_pct, reference_price,
 * quantity) são mass-assignable; origens, resultados, versão e autores só o PriceSimulationService grava.
 */
class PriceSimulation extends Model implements GuardsDeletion
{
    /** @use HasFactory<PriceSimulationFactory> */
    use Auditable, BelongsToCompany, HasFactory, HasPublicUuid;

    public const VERDICTS = ['worth_it', 'not_worth_it', 'no_reference'];

    public const ORIGINS = ['quote', 'tender_item', 'standalone'];

    public const PERIODS = ['30', '90', 'all', 'custom'];

    /**
     * @var list<string>
     */
    protected $fillable = ['title', 'cost', 'freight', 'tax_pct', 'margin_pct', 'reference_price', 'quantity'];

    protected function casts(): array
    {
        return [
            'cost' => 'decimal:2',
            'freight' => 'decimal:2',
            'tax_pct' => 'decimal:2',
            'margin_pct' => 'decimal:2',
            'reference_price' => 'decimal:2',
            'quantity' => 'decimal:3',
            'final_price' => 'decimal:2',
            'net_margin' => 'decimal:2',
            'worth_it' => 'boolean',
            'calculation_version' => 'integer',
        ];
    }

    /**
     * Nome para a auditoria de exclusão (Auditable lê "name"): título ou UUID.
     */
    protected function name(): Attribute
    {
        return Attribute::get(fn () => ($this->title !== null && $this->title !== '') ? $this->title : $this->uuid);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class);
    }

    public function tenderItem(): BelongsTo
    {
        return $this->belongsTo(TenderItem::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function verdict(): ?PriceVerdict
    {
        return PriceVerdict::fromNullableBool($this->worth_it);
    }

    /**
     * Recalcula das colunas gravadas (versão 2: frete total; a 1 era por unidade, convertida pela migration): %, totais, composição e explicação.
     */
    public function result(): PriceResult
    {
        return PriceCalculator::calculate(PriceInput::fromStrings(
            (string) $this->cost, (string) $this->freight, (string) $this->tax_pct, (string) $this->margin_pct,
            $this->reference_price === null ? null : (string) $this->reference_price, (string) $this->quantity,
        ));
    }

    /**
     * Como result(), mas null quando os valores gravados ficam fora da faixa da calculadora (ex.: frete total
     * convertido acima do limite de entrada).
     */
    public function tryResult(): ?PriceResult
    {
        try {
            return $this->result();
        } catch (InvalidPriceInput|PriceOutOfRange) {
            return null;
        }
    }

    public function origin(): string
    {
        return $this->quote_id !== null ? 'quote' : ($this->tender_item_id !== null ? 'tender_item' : 'standalone');
    }

    /**
     * Título ou rótulo montado na hora pela origem, respeitando a visibilidade (D8). Só usa relações
     * já carregadas (o controller só carrega o que o usuário pode ver).
     */
    public function label(SimulationVisibility $see): string
    {
        if (is_string($this->title) && $this->title !== '') {
            return $this->title;
        }

        $item = $see->tenders && $this->relationLoaded('tenderItem') ? $this->tenderItem : null;
        $quote = $see->quotes && $this->relationLoaded('quote') ? $this->quote : null;
        $product = $this->relationLoaded('product') ? $this->product?->name : null;

        if ($item !== null) {
            return collect([$item->tender->number, __('price_simulations.item_n', ['number' => $item->number]), $product])->filter()->implode(' · ');
        }

        if ($quote !== null) {
            return collect([$quote->code(), $quote->relationLoaded('supplier') ? $quote->supplier->name : null])->filter()->implode(' · ');
        }

        return $product ?? __('price_simulations.standalone_title');
    }

    /**
     * Sem bloqueios no M4 (o M5 decide se o uso no pós-venda bloqueia).
     */
    public function deletionBlockers(): array
    {
        return [];
    }

    public function scopeListOrder(Builder $query): Builder
    {
        return $query->orderByDesc($this->qualifyColumn('created_at'))->orderByDesc($this->qualifyColumn('id'));
    }

    /**
     * Filtros da lista e do CSV: q, verdict, origin, tender, period, from, to. Sem "Ver" em Editais
     * ou Orçamentos o filtro/busca daquele módulo é ignorado (SEC1-01).
     *
     * @param  array<string, mixed>  $filters
     */
    public function scopeFilter(Builder $query, array $filters, Company $company, SimulationVisibility $see): Builder
    {
        $term = trim((string) ($filters['q'] ?? ''));

        if ($term !== '') {
            $query->where(function (Builder $inner) use ($term, $see) {
                $inner->whereRaw($this->qualifyColumn('title')." like ? escape '".Search::ESCAPE."'", [Search::like($term)])
                    ->orWhereIn('product_id', Search::apply(Product::query()->select('id'), ['name'], $term));

                if ($see->quotes && preg_match('/^(?:orc-?)?0*(\d{1,9})$/i', $term, $m) === 1) {
                    $inner->orWhereIn('quote_id', Quote::query()->select('id')->where('number', (int) $m[1]));
                }
            });
        }

        match ($filters['verdict'] ?? null) {
            'worth_it' => $query->where($this->qualifyColumn('worth_it'), true),
            'not_worth_it' => $query->where($this->qualifyColumn('worth_it'), false),
            'no_reference' => $query->whereNull($this->qualifyColumn('worth_it')),
            default => null,
        };

        match ($filters['origin'] ?? null) {
            'quote' => $query->whereNotNull($this->qualifyColumn('quote_id')),
            'tender_item' => $query->whereNull($this->qualifyColumn('quote_id'))->whereNotNull($this->qualifyColumn('tender_item_id')),
            'standalone' => $query->whereNull($this->qualifyColumn('quote_id'))->whereNull($this->qualifyColumn('tender_item_id')),
            default => null,
        };

        if ($see->tenders && ! empty($filters['tender'])) {
            $query->whereIn('tender_item_id', TenderItem::query()->select('id')
                ->whereIn('tender_id', Tender::query()->select('id')->where('uuid', $filters['tender'])));
        }

        $this->applyPeriod($query, $filters, $company);

        return $query;
    }

    /**
     * Período por created_at no fuso da empresa (o banco guarda UTC).
     *
     * @param  array<string, mixed>  $filters
     */
    private function applyPeriod(Builder $query, array $filters, Company $company): void
    {
        $column = $this->qualifyColumn('created_at');
        $period = $filters['period'] ?? 'all';
        $zone = $company->timezone();

        if (in_array($period, ['30', '90'], true)) {
            $query->where($column, '>=', $company->today()->subDays((int) $period)->utc());

            return;
        }

        if ($period === 'custom') {
            if (! empty($filters['from'])) {
                $query->where($column, '>=', CarbonImmutable::parse($filters['from'], $zone)->startOfDay()->utc());
            }

            if (! empty($filters['to'])) {
                $query->where($column, '<', CarbonImmutable::parse($filters['to'], $zone)->addDay()->startOfDay()->utc());
            }
        }
    }
}
