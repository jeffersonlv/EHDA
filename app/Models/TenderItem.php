<?php

namespace App\Models;

use App\Enums\TenderItemResult;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUuid;
use App\Support\DecimalQuantity;
use Database\Factories\TenderItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Item do edital (ADR-0010). Sem rota nem policy própria: editado no formulário do edital.
 * tender_id/product_id resolvidos pelo TenderService; colunas de resultado só pelo M5.
 */
class TenderItem extends Model
{
    /** @use HasFactory<TenderItemFactory> */
    use Auditable, BelongsToCompany, HasFactory, HasPublicUuid;

    /**
     * @var list<string>
     */
    protected $fillable = ['number', 'unit', 'quantity', 'reference_price'];

    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'quantity' => 'decimal:3',
            'reference_price' => 'decimal:2',
            'result' => TenderItemResult::class,
            'position' => 'integer',
            'awarded_unit_price' => 'decimal:2',
            'awarded_total' => 'decimal:2',
            'result_informed_at' => 'immutable_datetime',
        ];
    }

    public function tender(): BelongsTo
    {
        return $this->belongsTo(Tender::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function quotes(): HasMany
    {
        return $this->hasMany(Quote::class);
    }

    public function priceSimulations(): HasMany
    {
        return $this->hasMany(PriceSimulation::class);
    }

    public function commitmentNoteItems(): HasMany
    {
        return $this->hasMany(CommitmentNoteItem::class);
    }

    public function informedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'result_informed_by');
    }

    public function isWon(): bool
    {
        return $this->result === TenderItemResult::Won;
    }

    /**
     * Quantidade vencida (milésimos): a quantidade do item.
     */
    public function wonQuantityMilli(): int
    {
        return DecimalQuantity::toThousandths((string) $this->quantity);
    }

    /**
     * R13: quantidade já empenhada em todas as notas (milésimos). $exceptNoteId tira a nota em edição.
     */
    public function empenhadoMilli(?int $exceptNoteId = null): int
    {
        return (int) $this->commitmentNoteItems()
            ->when($exceptNoteId !== null, fn ($q) => $q->where('commitment_note_id', '!=', $exceptNoteId))
            ->get(['quantity'])
            ->sum(fn (CommitmentNoteItem $i) => DecimalQuantity::toThousandths((string) $i->quantity));
    }

    /**
     * Resultado informado: o item não sai nem muda produto/quantidade/unidade.
     */
    public function isLocked(): bool
    {
        return ($this->result ?? TenderItemResult::Pending) !== TenderItemResult::Pending;
    }

    /**
     * Quantidade sem zeros à direita, no formato brasileiro ("400", "12,5", "2.000").
     */
    public function formattedQuantity(): string
    {
        return self::formatQuantity((string) $this->quantity);
    }

    public static function formatQuantity(string $quantity): string
    {
        [$int, $dec] = array_pad(explode('.', $quantity), 2, '');
        $dec = rtrim($dec, '0');

        return number_format((float) $int, 0, ',', '.').($dec === '' ? '' : ','.$dec);
    }
}
