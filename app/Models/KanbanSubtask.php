<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUuid;
use App\Models\Contracts\GuardsDeletion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Subtarefa de um cartão do Kanban (ADR-0030).
 */
class KanbanSubtask extends Model implements GuardsDeletion
{
    use BelongsToCompany, HasPublicUuid;

    /**
     * @var list<string>
     */
    protected $fillable = ['title'];

    protected $attributes = ['done_at' => null];

    protected function casts(): array
    {
        return ['done_at' => 'datetime'];
    }

    public function card(): BelongsTo
    {
        return $this->belongsTo(KanbanCard::class, 'kanban_card_id');
    }

    public function deletionBlockers(): array
    {
        return [];
    }
}
