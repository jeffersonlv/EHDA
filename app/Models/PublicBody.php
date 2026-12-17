<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUuid;
use App\Models\Contracts\GuardsDeletion;
use App\Support\Search;
use Database\Factories\PublicBodyFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Órgão público: nome (A01: a UASG agora é do edital) e dados complementares opcionais.
 */
class PublicBody extends Model implements GuardsDeletion
{
    /** @use HasFactory<PublicBodyFactory> */
    use Auditable, BelongsToCompany, HasFactory, HasPublicUuid, SoftDeletes;

    public const SPHERES = ['federal', 'estadual', 'municipal'];

    public const POWERS = ['executivo', 'legislativo', 'judiciario'];

    public const STATES = [
        'AC', 'AL', 'AP', 'AM', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MT', 'MS', 'MG', 'PA',
        'PB', 'PR', 'PE', 'PI', 'RJ', 'RN', 'RS', 'RO', 'RR', 'SC', 'SP', 'SE', 'TO',
    ];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name', 'cnpj', 'sphere', 'power', 'state', 'city', 'address', 'phone', 'email',
        'responsible_name', 'responsible_contact', 'purchase_portal', 'notes',
    ];

    public function tenders(): HasMany
    {
        return $this->hasMany(Tender::class);
    }

    /**
     * Plano 2.9/M2 2.8: órgão com qualquer edital não sai (+ FK restrictOnDelete em tenders.public_body_id).
     */
    public function deletionBlockers(): array
    {
        $count = $this->tenders()->count();

        return $count > 0 ? [trans_choice('tenders.blockers.public_body', $count, ['count' => $count])] : [];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function scopeFilter(Builder $query, array $filters): Builder
    {
        return Search::apply($query, ['name'], $filters['q'] ?? null)
            ->when($filters['sphere'] ?? null, fn (Builder $q, string $sphere) => $q->where('sphere', $sphere))
            ->when($filters['state'] ?? null, fn (Builder $q, string $state) => $q->where('state', $state));
    }
}
