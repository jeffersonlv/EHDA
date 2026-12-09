<?php

namespace App\Models;

use App\Enums\ProductType;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUuid;
use App\Models\Contracts\GuardsDeletion;
use App\Support\Search;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Produto ou serviço, com termo de referência (descrição + especificação).
 * segment_id não é mass-assignable: o ProductService resolve o segmento pelo UUID na empresa.
 */
class Product extends Model implements GuardsDeletion
{
    /** @use HasFactory<ProductFactory> */
    use Auditable, BelongsToCompany, HasFactory, HasPublicUuid, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = ['name', 'type', 'unit', 'description', 'specification'];

    /**
     * @var list<string>
     */
    protected array $auditSummarized = ['description', 'specification'];

    protected function casts(): array
    {
        return [
            'type' => ProductType::class,
        ];
    }

    public function segment(): BelongsTo
    {
        return $this->belongsTo(Segment::class);
    }

    public function suppliers(): BelongsToMany
    {
        return $this->belongsToMany(Supplier::class)->withTimestamps();
    }

    public function tenderItems(): HasMany
    {
        return $this->hasMany(TenderItem::class);
    }

    public function quotes(): HasMany
    {
        return $this->hasMany(Quote::class);
    }

    /**
     * Plano 2.9: item de edital bloqueia (M2, + FK restrictOnDelete em tender_items.product_id) e
     * orçamento também (M3, tabela 2.7, + FK em quotes.product_id); a simulação entra no M4.
     * Permitido: os vínculos com fornecedores somem pela FK.
     */
    public function deletionBlockers(): array
    {
        $blockers = [];
        $count = $this->tenderItems()->distinct()->count('tender_id');

        if ($count > 0) {
            $blockers[] = trans_choice('tenders.blockers.product', $count, ['count' => $count]);
        }

        $quotes = $this->quotes()->count();

        if ($quotes > 0) {
            $blockers[] = trans_choice('quotes.blockers.product', $quotes, ['count' => $quotes]);
        }

        $simulations = $this->priceSimulations()->count();

        if ($simulations > 0) {
            $blockers[] = trans_choice('price_simulations.blockers.used', $simulations, ['count' => $simulations]);
        }

        return $blockers;
    }

    public function priceSimulations(): HasMany
    {
        return $this->hasMany(PriceSimulation::class);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function scopeFilter(Builder $query, array $filters): Builder
    {
        // A01: a busca também acha o produto pelo nome do segmento.
        $term = trim((string) ($filters['q'] ?? ''));

        if ($term !== '') {
            $query->where(function (Builder $inner) use ($term) {
                Search::apply($inner, ['name'], $term);
                $inner->orWhereIn('segment_id', Search::apply(Segment::query()->select('id'), ['name'], $term));
            });
        }

        if (! empty($filters['segment'])) {
            $query->whereIn('segment_id', Segment::query()->select('id')->where('uuid', $filters['segment']));
        }

        if (! empty($filters['type'])) {
            $query->where('type', $filters['type']);
        }

        return $query;
    }
}
