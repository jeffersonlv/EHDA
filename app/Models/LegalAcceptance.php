<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Aceite dos Termos de Uso e da Política de Privacidade (ADR-0026). Só inclusão: nunca é alterado.
 */
class LegalAcceptance extends Model
{
    use BelongsToCompany, HasPublicUuid;

    public $timestamps = false;

    protected $fillable = ['user_id', 'version', 'accepted_at', 'ip'];

    protected function casts(): array
    {
        return ['accepted_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
