<?php

namespace App\Models;

use App\Enums\PermissionEffect;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ajuste individual permitir/negar sobre o perfil (ADR-0012). Sem company_id nem
 * UUID: é filho de User, nunca aparece em URL e só é gravado pelo PermissionManager.
 */
class UserPermissionOverride extends Model
{
    protected $fillable = [
        'module',
        'action',
        'effect',
    ];

    protected function casts(): array
    {
        return [
            'effect' => PermissionEffect::class,
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
