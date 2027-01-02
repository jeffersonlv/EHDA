<?php

namespace App\Services\Legal;

use App\Models\AuditLog;
use App\Models\LegalAcceptance;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Quem precisa aceitar os termos e o registro do aceite (ADR-0026).
 * O administrador da plataforma é o dono do sistema e não aceita.
 */
class LegalAcceptanceService
{
    public static function version(): string
    {
        return (string) config('legal.version');
    }

    public function isPending(User $user): bool
    {
        return config('legal.enforced')
            && ! $user->isPlatformAdmin()
            && ! $this->hasAccepted($user);
    }

    public function hasAccepted(User $user): bool
    {
        return $this->acceptancesOf($user)->where('version', self::version())->exists();
    }

    /** Já aceitou outra versão: a tela avisa que o texto mudou. */
    public function acceptedAnotherVersion(User $user): bool
    {
        return $this->acceptancesOf($user)->where('version', '!=', self::version())->exists();
    }

    public function accept(User $user, ?string $ip): void
    {
        $acceptance = LegalAcceptance::query()->firstOrCreate(
            ['user_id' => $user->getKey(), 'version' => self::version()],
            ['accepted_at' => now(), 'ip' => $ip],
        );

        if ($acceptance->wasRecentlyCreated) {
            AuditLog::record('legal.accepted', $acceptance, ['version' => $acceptance->version], $user);
        }
    }

    private function acceptancesOf(User $user): Builder
    {
        return LegalAcceptance::query()->where('user_id', $user->getKey());
    }
}
