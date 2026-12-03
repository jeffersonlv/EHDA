<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUuid;
use App\Support\PostSale\ItemMargin;
use App\Support\PostSale\ItemMarginInput;
use App\Support\PostSale\MarginCalculator;
use App\Support\PostSale\PostSaleException;
use Database\Factories\PurchaseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Compra de um item de empenho (M5b, 1:1, P6). Só os campos do formulário são mass-assignable; vínculos,
 * delivery_due_at e autores são gravados pelo PurchaseService. Margens não são gravadas (R4–R8 na leitura).
 */
class Purchase extends Model
{
    /** @use HasFactory<PurchaseFactory> */
    use Auditable, BelongsToCompany, HasFactory, HasPublicUuid;

    /**
     * @var list<string>
     */
    protected $fillable = ['purchased_at', 'unit_cost', 'freight', 'delivery_days', 'estimated_tax_pct'];

    protected function casts(): array
    {
        return [
            'purchased_at' => 'date',
            'delivery_due_at' => 'date',
            'received_at' => 'date',
            'unit_cost' => 'decimal:2',
            'freight' => 'decimal:2',
            'delivery_days' => 'integer',
            'estimated_tax_pct' => 'decimal:2',
        ];
    }

    public function commitmentNoteItem(): BelongsTo
    {
        return $this->belongsTo(CommitmentNoteItem::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class);
    }

    /**
     * R4–R9 desta compra sobre a linha de empenho (com o tributo real da NF, se houver); null se o cálculo estoura
     * (a tela mostra "—").
     */
    public function margin(?CommitmentNoteItem $line = null, ?string $actualTaxPct = null): ?ItemMargin
    {
        $line ??= $this->commitmentNoteItem;

        try {
            return MarginCalculator::item(ItemMarginInput::fromStrings(
                (string) $line->unit_price, (string) $line->quantity, (string) $this->unit_cost, (string) $this->freight,
                $this->estimated_tax_pct === null ? null : (string) $this->estimated_tax_pct, $actualTaxPct,
            ));
        } catch (PostSaleException) {
            return null;
        }
    }
}
