<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUuid;
use App\Models\Contracts\GuardsDeletion;
use Database\Factories\KanbanBoardFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Quadro do Kanban da empresa (ADR-0030). Privado: só quem criou, os membros escolhidos e o Admin da empresa veem.
 */
class KanbanBoard extends Model implements GuardsDeletion
{
    /** @use HasFactory<KanbanBoardFactory> */
    use Auditable, BelongsToCompany, HasFactory, HasPublicUuid;

    /**
     * @var list<string>
     */
    protected $fillable = ['name', 'description', 'is_private'];

    /**
     * @var list<string>
     */
    protected array $auditSummarized = ['description'];

    protected $attributes = ['is_private' => false];

    protected function casts(): array
    {
        return ['is_private' => 'boolean'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'kanban_board_members');
    }

    public function columns(): HasMany
    {
        return $this->hasMany(KanbanColumn::class)->orderBy('position')->orderBy('id');
    }

    public function cards(): HasMany
    {
        return $this->hasMany(KanbanCard::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(KanbanActivity::class);
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isCompanyAdmin()) {
            return $query;
        }

        return $query->where(fn (Builder $q) => $q
            ->where('is_private', false)
            ->orWhere('created_by', $user->getKey())
            ->orWhereHas('members', fn (Builder $m) => $m->whereKey($user->getKey())));
    }

    public function isVisibleTo(User $user): bool
    {
        return ! $this->is_private
            || $this->isManagedBy($user)
            || $this->members()->whereKey($user->getKey())->exists();
    }

    /**
     * Quem muda os dados e a privacidade do quadro: quem criou e o Admin da empresa.
     */
    public function isManagedBy(User $user): bool
    {
        return $user->isCompanyAdmin() || ($this->created_by !== null && (int) $this->created_by === (int) $user->getKey());
    }

    /**
     * Sem bloqueio: a tela confirma dizendo quantos cartões somem junto.
     */
    public function deletionBlockers(): array
    {
        return [];
    }
}
