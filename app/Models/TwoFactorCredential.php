<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Login em duas etapas (ADR-0029): segredo do aplicativo autenticador e códigos de reserva, cifrados no banco.
 * Filha de User sem URL: só é lida pelo usuário já resolvido. Nunca vai para a auditoria.
 */
class TwoFactorCredential extends Model
{
    /** Minutos para confirmar o QR code antes de ele perder a validade. */
    private const PENDING_MINUTES = 15;

    protected $fillable = ['user_id', 'secret', 'recovery_codes', 'last_used_step', 'confirmed_at'];

    protected $hidden = ['secret', 'recovery_codes'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'secret' => 'encrypted',
            'recovery_codes' => 'encrypted:array',
            'last_used_step' => 'integer',
            'confirmed_at' => 'datetime',
        ];
    }

    public static function activeFor(User $user): ?self
    {
        return self::query()->where('user_id', $user->getKey())->whereNotNull('confirmed_at')->first();
    }

    public static function pendingFor(User $user): ?self
    {
        return self::query()
            ->where('user_id', $user->getKey())
            ->whereNull('confirmed_at')
            ->where('created_at', '>', now()->subMinutes(self::PENDING_MINUTES))
            ->first();
    }
}
