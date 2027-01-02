<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Linha do histórico de um quadro (ADR-0030). Guarda os nomes da época: o cartão ou a coluna podem não existir mais.
 */
class KanbanActivity extends Model
{
    use BelongsToCompany, HasPublicUuid;

    public const UPDATED_AT = null;

    /**
     * @var list<string>
     */
    protected $fillable = ['event', 'meta'];

    protected function casts(): array
    {
        return ['meta' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function describe(): string
    {
        return __('kanban.activity.events.'.$this->event, $this->meta);
    }
}
