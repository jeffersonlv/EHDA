<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUuid;
use App\Models\Contracts\GuardsDeletion;
use Database\Factories\SegmentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Segmento do catálogo (módulo de permissão "products").
 */
class Segment extends Model implements GuardsDeletion
{
    /** @use HasFactory<SegmentFactory> */
    use Auditable, BelongsToCompany, HasFactory, HasPublicUuid;

    /**
     * @var list<string>
     */
    protected $fillable = ['name'];

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /**
     * Plano 2.9: segmento com produtos não é excluído (+ FK restrictOnDelete em products.segment_id).
     */
    public function deletionBlockers(): array
    {
        $count = $this->products()->count();

        return $count > 0 ? [trans_choice('products.segments.delete_blocked', $count, ['count' => $count])] : [];
    }
}
