<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUuid;
use App\Models\Contracts\GuardsDeletion;
use Database\Factories\CommitmentNoteFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Nota de empenho (M5a, ADR-0010). number e issued_at vêm do formulário; tender_id, amount (R3, soma dos
 * itens) e created_by/updated_by são gravados pelo CommitmentNoteService (fora do $fillable).
 */
class CommitmentNote extends Model implements GuardsDeletion
{
    /** @use HasFactory<CommitmentNoteFactory> */
    use Auditable, BelongsToCompany, HasFactory, HasPublicUuid;

    /**
     * @var list<string>
     */
    protected $fillable = ['number', 'issued_at'];

    protected function casts(): array
    {
        return [
            'issued_at' => 'date',
            'amount' => 'decimal:2',
        ];
    }

    public function tender(): BelongsTo
    {
        return $this->belongsTo(Tender::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(CommitmentNoteItem::class)->orderBy('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * M5b (2.9): item do empenho com compra bloqueia a exclusão (a nota fiscal voltará com o seu bloqueio).
     */
    public function deletionBlockers(): array
    {
        $withPurchase = $this->items()->whereHas('purchase')->count();

        return $withPurchase > 0 ? [trans_choice('post_sale.blockers.note', $withPurchase, ['count' => $withPurchase])] : [];
    }
}
