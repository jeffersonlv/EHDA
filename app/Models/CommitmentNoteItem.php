<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUuid;
use App\Support\Money;
use App\Support\PostSale\AwardedTotal;
use App\Support\PostSale\PostSaleException;
use Database\Factories\CommitmentNoteItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Linha da nota de empenho (M5a): item VENCIDO do mesmo edital. Sem auditoria própria: o serviço audita
 * commitment_notes.items_synced. O total da linha não é gravado (R2).
 */
class CommitmentNoteItem extends Model
{
    /** @use HasFactory<CommitmentNoteItemFactory> */
    use BelongsToCompany, HasFactory, HasPublicUuid;

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'unit_price' => 'decimal:2'];
    }

    /**
     * Quantidades já empenhadas por item (uma consulta): tender_item_id => lista de quantidades (texto do banco).
     * $exceptNoteId tira a nota em edição da soma (R13).
     *
     * @param  list<int>  $itemIds
     * @return array<int, list<string>>
     */
    public static function quantitiesByItem(array $itemIds, ?int $exceptNoteId = null): array
    {
        return static::query()->whereIn('tender_item_id', $itemIds)
            ->when($exceptNoteId !== null, fn ($q) => $q->where('commitment_note_id', '!=', $exceptNoteId))
            ->get(['tender_item_id', 'quantity'])
            ->groupBy('tender_item_id')
            ->map(fn ($rows) => $rows->map(fn ($r) => (string) $r->quantity)->all())
            ->all();
    }

    public function note(): BelongsTo
    {
        return $this->belongsTo(CommitmentNote::class, 'commitment_note_id');
    }

    public function tenderItem(): BelongsTo
    {
        return $this->belongsTo(TenderItem::class);
    }

    public function purchase(): HasOne
    {
        return $this->hasOne(Purchase::class);
    }

    public function invoiceItem(): HasOne
    {
        return $this->hasOne(InvoiceItem::class);
    }

    /**
     * R2: valor da linha em centavos; null se estourar ou der zero (a tela mostra "—").
     */
    public function saleCents(): ?int
    {
        try {
            return AwardedTotal::cents((string) $this->unit_price, (string) $this->quantity);
        } catch (PostSaleException) {
            return null;
        }
    }

    public function formattedSale(): string
    {
        $cents = $this->saleCents();

        return $cents === null ? '—' : Money::format($cents);
    }
}
