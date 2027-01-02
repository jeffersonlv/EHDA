<?php

namespace App\Models;

use App\Enums\KanbanCardColor;
use App\Enums\KanbanPriority;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUuid;
use App\Models\Contracts\GuardsDeletion;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Cartão do Kanban (ADR-0030). Coluna, posição e conclusão só o CardService grava.
 */
class KanbanCard extends Model implements GuardsDeletion
{
    use Auditable, BelongsToCompany, HasPublicUuid;

    /**
     * @var list<string>
     */
    protected $fillable = ['title', 'description', 'priority', 'color', 'due_date', 'tender_id', 'public_body_id', 'product_id', 'supplier_id'];

    /**
     * @var list<string>
     */
    protected array $auditSummarized = ['description'];

    /**
     * @var list<string>
     */
    protected array $auditIgnored = ['position'];

    protected $attributes = ['description' => null, 'priority' => 'none', 'color' => null, 'due_date' => null, 'done_at' => null, 'archived_at' => null];

    protected function casts(): array
    {
        return ['priority' => KanbanPriority::class, 'color' => KanbanCardColor::class, 'due_date' => 'date', 'done_at' => 'datetime', 'archived_at' => 'datetime', 'position' => 'integer'];
    }

    public function board(): BelongsTo
    {
        return $this->belongsTo(KanbanBoard::class, 'kanban_board_id');
    }

    public function column(): BelongsTo
    {
        return $this->belongsTo(KanbanColumn::class, 'kanban_column_id');
    }

    public function tender(): BelongsTo
    {
        return $this->belongsTo(Tender::class);
    }

    public function publicBody(): BelongsTo
    {
        return $this->belongsTo(PublicBody::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function assignees(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'kanban_card_assignees')->orderBy('name');
    }

    public function subtasks(): HasMany
    {
        return $this->hasMany(KanbanSubtask::class)->orderBy('id');
    }

    /**
     * Vence no fim do dia, no fuso da empresa ($today vem de Company::today()).
     */
    public function isOverdue(CarbonInterface $today): bool
    {
        return $this->done_at === null && $this->due_date !== null && $this->due_date->toDateString() < $today->toDateString();
    }

    public function deletionBlockers(): array
    {
        return [];
    }
}
