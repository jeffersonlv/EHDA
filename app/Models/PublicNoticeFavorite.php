<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUuid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Licitação do PNCP favoritada pela empresa (ADR-0003 via BelongsToCompany).
 * Sem usuários em "users" = visível para a empresa toda; com usuários = só para eles.
 */
class PublicNoticeFavorite extends Model
{
    use BelongsToCompany, HasPublicUuid;

    protected $fillable = ['public_notice_uuid'];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'public_notice_favorite_users', 'public_notice_favorite_id', 'user_id');
    }

    /** Favoritos que este usuário enxerga: os da empresa toda e os dirigidos a ele. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->where(function (Builder $q) use ($user) {
            $q->whereDoesntHave('users')
                ->orWhereHas('users', fn (Builder $u) => $u->whereKey($user->getKey()));
        });
    }
}
