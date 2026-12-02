<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Derruba as sessões abertas de um usuário (senha redefinida, troca da senha do admin,
 * usuário desativado, empresa suspensa). OWASP A07.
 *
 * Só funciona com SESSION_DRIVER=database (ADR-0014). Com outro driver nada é apagado:
 * o fato vai para o log de segurança (SEC-14) e o ProductionHardening avisa no boot.
 */
class SessionTerminator
{
    public function terminateAll(User $user): int
    {
        return $this->run(fn (Builder $sessions) => $sessions->where('user_id', $user->getKey()), $user->getKey());
    }

    /**
     * Todas as sessões do usuário, menos a atual (troca da própria senha).
     */
    public function terminateOthers(User $user, string $currentSessionId): int
    {
        return $this->run(
            fn (Builder $sessions) => $sessions->where('user_id', $user->getKey())->where('id', '!=', $currentSessionId),
            $user->getKey(),
        );
    }

    /**
     * Sessões de todos os usuários de uma empresa (suspensão), em uma única consulta.
     */
    public function terminateCompany(int $companyId): int
    {
        return $this->run(
            fn (Builder $sessions) => $sessions->whereIn('user_id', DB::table('users')->where('company_id', $companyId)->select('id')),
            null,
        );
    }

    public static function supported(): bool
    {
        return config('session.driver') === 'database';
    }

    /**
     * @param  callable(Builder): Builder  $scope
     */
    private function run(callable $scope, ?int $userId): int
    {
        if (! self::supported()) {
            Log::channel('security')->warning('Sessões não encerradas: SESSION_DRIVER não é "database".', [
                'driver' => config('session.driver'),
                'user_id' => $userId,
            ]);

            return 0;
        }

        return $scope(DB::connection(config('session.connection'))->table(config('session.table', 'sessions')))->delete();
    }
}
