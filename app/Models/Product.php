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

/**
 * Produto ou serviço, com termo de referência (descrição + especificação).
 * segment_id não é mass-assignable: o ProductService resolve o segmento pelo UUID na empresa.
 */
class Product extends Model implements GuardsDeletion
{
    /** @use HasFactory<ProductFactory> */
    use Auditable, BelongsToCompany, HasFactory, HasPublicUuid;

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

    /**
     * Plano 2.9: bloqueios por item de edital, orçamento e simulação entram no M2/M3/M4.
     * Permitido: os vínculos com fornecedores somem pela FK (cascade).
     */
    public function deletionBlockers(): array
    {
        return [];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function scopeFilter(Builder $query, array $filters): Builder
    {
        Search::apply($query, ['name'], $filters['q'] ?? null);

        if (! empty($filters['segment'])) {
            $query->whereIn('segment_id', Segment::query()->select('id')->where('uuid', $filters['segment']));
        }

        if (! empty($filters['type'])) {
            $query->where('type', $filters['type']);
        }

        return $query;
    }
}
