<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUuid;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Item da nota fiscal (A03a). Sem auditoria própria: o serviço audita invoices.items_synced.
 */
class InvoiceItem extends Model
{
    use BelongsToCompany, HasPublicUuid;

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'tax_pct' => 'decimal:2'];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function commitmentNoteItem(): BelongsTo
    {
        return $this->belongsTo(CommitmentNoteItem::class);
    }

    /**
     * R9: tributo real do item em centavos, sobre o valor da NF; null sem tributo informado.
     */
    public function actualTaxCents(): ?int
    {
        $bp = $this->tax_pct === null ? null : Money::percentToBasisPoints((string) $this->tax_pct);

        return $bp === null ? null : Money::roundDiv(Money::toCents((string) $this->amount) * $bp, 10_000);
    }
}
