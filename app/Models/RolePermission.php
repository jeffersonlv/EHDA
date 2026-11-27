<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Linha da matriz de um perfil (ADR-0012). Sem company_id nem UUID: é filha de
 * Role, nunca aparece em URL e só é lida a partir do perfil (já isolado por empresa).
 * Gravada apenas pelo PermissionManager.
 */
class RolePermission extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'module',
        'action',
    ];

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }
}
