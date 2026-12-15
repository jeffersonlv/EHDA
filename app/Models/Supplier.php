<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUuid;
use App\Models\Contracts\GuardsDeletion;
use App\Support\Cnpj;
use App\Support\Search;
use Database\Factories\SupplierFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;

/**
 * Fornecedor (ADR-0005): N contatos com um principal, N:M com produtos.
 * Segmentos atendidos são derivados dos produtos vinculados (D8/P3).
 */
class Supplier extends Model implements GuardsDeletion
{
    /** @use HasFactory<SupplierFactory> */
    use Auditable, BelongsToCompany, HasFactory, HasPublicUuid, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = ['name', 'legal_name', 'cnpj', 'active'];

    protected $attributes = [
        'active' => true,
    ];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
        ];
    }

    /**
     * CNPJ gravado sem máscara e em maiúsculas (igual a Company).
     */
    protected function cnpj(): Attribute
    {
        return Attribute::make(set: fn (?string $value) => $value === null || trim($value) === '' ? null : Cnpj::normalize($value));
    }

    public function formattedCnpj(): string
    {
        return Cnpj::format($this->cnpj);
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(SupplierContact::class)->orderByDesc('is_primary')->orderBy('name')->orderBy('id');
    }

    public function primaryContact(): HasOne
    {
        return $this->hasOne(SupplierContact::class)->where('is_primary', true);
    }

    /**
     * Catálogo: arquivos e links, mais recentes primeiro.
     */
    public function catalogItems(): HasMany
    {
        return $this->hasMany(SupplierCatalogItem::class)->orderByDesc('created_at')->orderByDesc('id');
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class)->withTimestamps();
    }

    /**
     * Segmentos distintos dos produtos vinculados, por nome (exige products.segment carregado).
     *
     * @return Collection<int, Segment>
     */
    public function segments(): Collection
    {
        return $this->products->pluck('segment')->filter()->unique('id')->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    /**
     * Plano 2.9 / P5: qualquer orçamento (M3, aguardando ou respondido) ou compra (M5) bloqueia; o fornecedor pode ser desativado.
     * Permitido: contatos saem pelo SupplierService (auditados, S-04); vínculos somem pela FK.
     */
    public function deletionBlockers(): array
    {
        $quotes = $this->quotes()->count();
        $blockers = $quotes > 0 ? [trans_choice('quotes.blockers.supplier', $quotes, ['count' => $quotes])] : [];

        // M5b (2.9): compra que usa o fornecedor bloqueia.
        $purchases = Purchase::query()->where('supplier_id', $this->getKey())->count();

        return $purchases > 0 ? [...$blockers, trans_choice('post_sale.blockers.purchases', $purchases, ['count' => $purchases])] : $blockers;
    }

    public function quotes(): HasMany
    {
        return $this->hasMany(Quote::class);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function scopeFilter(Builder $query, array $filters): Builder
    {
        $term = trim((string) ($filters['q'] ?? ''));

        if ($term !== '') {
            $digits = Cnpj::normalize($term);

            $query->where(function (Builder $inner) use ($term, $digits) {
                Search::apply($inner, ['name', 'legal_name'], $term);

                // CNPJ com ou sem máscara.
                if ($digits !== '' && preg_match('/^[0-9A-Z]+$/', $digits)) {
                    $inner->orWhereRaw($inner->getModel()->qualifyColumn('cnpj')." like ? escape '".Search::ESCAPE."'", [Search::like($digits)]);
                }
            });
        }

        if (! empty($filters['segment'])) {
            $query->whereHas('products', fn (Builder $products) => $products->whereIn(
                'segment_id',
                Segment::query()->select('id')->where('uuid', $filters['segment']),
            ));
        }

        if (! empty($filters['product'])) {
            $query->whereHas('products', fn (Builder $products) => $products->where('products.uuid', $filters['product']));
        }

        return $query;
    }
}
