<?php

namespace App\Services\TwoFactor;

use App\Models\User;
use App\Services\AuditLogger;

/**
 * Retira o segundo fator de outra pessoa (perdeu o celular e os códigos de reserva). Sempre auditado.
 */
class TwoFactorReset
{
    public function __construct(
        private readonly TwoFactorService $twoFactor,
        private readonly AuditLogger $audit,
    ) {}

    public function handle(User $user): bool
    {
        $removed = $this->twoFactor->disable($user);

        if ($removed) {
            $this->audit->log('users.two_factor_reset', $user);
        }

        return $removed;
    }
}
