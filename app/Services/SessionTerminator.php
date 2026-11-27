<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Derruba as sessões abertas de um usuário (senha redefinida, troca da senha do admin). OWASP A07.
 *
 * Só funciona com SESSION_DRIVER=database (ADR-0014). Com outro driver nada é apagado:
 * o fato vai para o log de segurança (SEC-14) e o ProductionHardening avisa no boot.
 */
class SessionTerminator
{
    public function terminateAll(User $user): int
    {
        if (! self::supported()) {
            Log::channel('security')->warning('Sessões não encerradas: SESSION_DRIVER não é "database".', [
                'driver' => config('session.driver'),
                'user_id' => $user->getKey(),
            ]);

            return 0;
        }

        return DB::connection(config('session.connection'))
            ->table(config('session.table', 'sessions'))
            ->where('user_id', $user->getKey())
            ->delete();
    }

    public static function supported(): bool
    {
        return config('session.driver') === 'database';
    }
}
