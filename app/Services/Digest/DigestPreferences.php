<?php

namespace App\Services\Digest;

use App\Enums\DigestType;
use App\Models\User;
use App\Services\AuditLogger;

/**
 * Preferências do resumo diário do próprio usuário (A03b). Tipos que o perfil não enxerga não aparecem na tela e,
 * por isso, mantêm o valor que já tinham (um perfil com mais acesso depois não "perde" a escolha anterior).
 */
class DigestPreferences
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  list<string>  $submitted  valores de DigestType marcados na tela
     */
    public function update(User $user, bool $enabled, array $submitted): void
    {
        $visible = DigestType::visibleFor($user);
        $visibleValues = array_map(fn (DigestType $t) => $t->value, $visible);
        $current = array_map(fn (DigestType $t) => $t->value, array_filter(DigestType::cases(), fn (DigestType $t) => $user->wantsDigestType($t)));
        $kept = array_values(array_diff($current, $visibleValues));
        $chosen = array_values(array_intersect($visibleValues, $submitted));
        $types = array_values(array_intersect(array_map(fn (DigestType $t) => $t->value, DigestType::cases()), [...$kept, ...$chosen]));

        $user->forceFill(['digest_enabled' => $enabled, 'digest_types' => $types])->save();

        $this->audit->log('account.digest_updated', $user, ['enabled' => $enabled, 'types' => $types], $user);
    }

    /**
     * Cancelamento pelo link assinado do e-mail: só desliga o resumo daquele usuário.
     */
    public function unsubscribe(string $uuid): void
    {
        $user = User::query()->where('uuid', $uuid)->first();

        if ($user === null || ! $user->digest_enabled) {
            return;
        }

        User::query()->whereKey($user->getKey())->update(['digest_enabled' => false]);
        $this->audit->log('account.digest_unsubscribed', $user, [], $user);
    }
}
