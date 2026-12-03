<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPostSaleAttachment;
use App\Models\Concerns\HasPublicUuid;
use Database\Factories\InvoiceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Nota fiscal de um empenho (A03a, 1:1, P10). Número, data e valor vêm do formulário; vínculos e autores são
 * gravados pelo InvoiceService. O tributo real fica nos itens e não é auditado aqui (só em invoices.items_synced).
 */
class Invoice extends Model
{
    /** @use HasFactory<InvoiceFactory> */
    use Auditable, BelongsToCompany, HasFactory, HasPostSaleAttachment, HasPublicUuid;

    /**
     * O anexo tem auditoria própria (attachment_*), sem caminho interno.
     *
     * @var list<string>
     */
    protected array $auditIgnored = ['attachment_path', 'attachment_original_name', 'attachment_size'];

    /**
     * @var list<string>
     */
    protected $fillable = ['number', 'issued_at', 'amount'];

    protected function casts(): array
    {
        return ['issued_at' => 'date', 'amount' => 'decimal:2'];
    }

    public function commitmentNote(): BelongsTo
    {
        return $this->belongsTo(CommitmentNote::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class)->orderBy('id');
    }
}
