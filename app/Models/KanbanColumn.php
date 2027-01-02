<?php

namespace App\Models;

use App\Enums\KanbanTone;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUuid;
use App\Models\Contracts\GuardsDeletion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Coluna de um quadro do Kanban (ADR-0030). "is_done": cartão nesta coluna conta como concluído.
 */
class KanbanColumn extends Model implements GuardsDeletion
{
    use Auditable, BelongsToCompany, HasPublicUuid;

    /**
     * @var list<string>
     */
    protected $fillable = ['name', 'tone', 'card_limit', 'is_done'];

    /**
     * @var list<string>
     */
    protected array $auditIgnored = ['position'];

    protected $attributes = ['card_limit' => null, 'is_done' => false];

    protected function casts(): array
    {
        return ['tone' => KanbanTone::class, 'card_limit' => 'integer', 'is_done' => 'boolean', 'position' => 'integer'];
    }

    public function board(): BelongsTo
    {
        return $this->belongsTo(KanbanBoard::class, 'kanban_board_id');
    }

    public function cards(): HasMany
    {
        return $this->hasMany(KanbanCard::class)->orderBy('position')->orderBy('id');
    }

    public function isOverLimit(int $cards): bool
    {
        return $this->card_limit !== null && $cards > $this->card_limit;
    }

    public function deletionBlockers(): array
    {
        $cards = $this->cards()->count();

        return $cards > 0 ? [trans_choice('kanban.columns.delete_blocked', $cards, ['count' => $cards])] : [];
    }
}
