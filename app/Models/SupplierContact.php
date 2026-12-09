<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUuid;
use App\Support\WhatsAppLink;
use Database\Factories\SupplierContactFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Contato do fornecedor (ADR-0005). Escrito só pelo SupplierService (sem rota própria, D1).
 * is_primary não é mass-assignable: a regra do principal fica no serviço.
 */
class SupplierContact extends Model
{
    /** @use HasFactory<SupplierContactFactory> */
    use Auditable, BelongsToCompany, HasFactory, HasPublicUuid;

    /**
     * @var list<string>
     */
    protected $fillable = ['name', 'phone', 'phone_is_whatsapp', 'mobile', 'email'];

    /**
     * LGPD: a auditoria registra só o nome do campo alterado.
     *
     * @var list<string>
     */
    protected array $auditRedacted = ['phone', 'mobile', 'email'];

    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
            'phone_is_whatsapp' => 'boolean',
        ];
    }

    protected function email(): Attribute
    {
        return Attribute::make(set: fn (?string $value) => $value === null || trim($value) === '' ? null : mb_strtolower(trim($value)));
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function quotes(): HasMany
    {
        return $this->hasMany(Quote::class, 'contact_id');
    }

    /**
     * Telefone para as listas: celular/WhatsApp, senão telefone.
     */
    public function displayPhone(): ?string
    {
        return $this->mobile ?: $this->phone;
    }

    /**
     * Link wa.me do campo telefone (a caixa é só dele). Não depende do celular exibido nas listas.
     */
    public function whatsappUrl(): ?string
    {
        return WhatsAppLink::url($this->phone, (bool) $this->phone_is_whatsapp);
    }
}
