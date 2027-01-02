<?php

namespace App\Services\TwoFactor;

use App\Models\TwoFactorCredential;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Quem já acertou a senha e ainda deve o código (ADR-0029). Fica só na sessão do servidor, por poucos minutos.
 */
class PendingLogin
{
    private const KEY = 'two_factor_pending';

    private const MINUTES = 10;

    /** segundos => tentativas de código por usuário */
    private const LIMITS = [60 => 5, 3600 => 20];

    public function store(Request $request, User $user): void
    {
        $request->session()->regenerate();
        $request->session()->put(self::KEY, [
            'user_id' => $user->getKey(),
            'password' => self::fingerprint($user),
            'remember' => $request->boolean('remember'),
            'until' => now()->addMinutes(self::MINUTES)->getTimestamp(),
        ]);
    }

    /**
     * Confere tudo de novo: entre a senha e o código, a conta pode ter sido desativada, a senha trocada
     * ou o segundo fator retirado. Em qualquer desses casos, volta ao login.
     */
    public function user(Request $request): ?User
    {
        $pending = $request->session()->get(self::KEY);

        if (! is_array($pending) || $pending['until'] <= now()->getTimestamp()) {
            return null;
        }

        $user = User::query()->find($pending['user_id']);

        $valid = $user !== null
            && $user->canSignIn()
            && ! $user->temporaryPasswordExpired()
            && hash_equals($pending['password'], self::fingerprint($user))
            && TwoFactorCredential::activeFor($user) !== null;

        return $valid ? $user : null;
    }

    public function remember(Request $request): bool
    {
        return (bool) $request->session()->get(self::KEY.'.remember', false);
    }

    public function canTry(User $user): bool
    {
        foreach (self::LIMITS as $seconds => $max) {
            if (RateLimiter::hit($this->limitKey($user, $seconds), $seconds) > $max) {
                return false;
            }
        }

        return true;
    }

    public function finish(Request $request, User $user): void
    {
        $request->session()->forget(self::KEY);

        foreach (array_keys(self::LIMITS) as $seconds) {
            RateLimiter::clear($this->limitKey($user, $seconds));
        }
    }

    private static function fingerprint(User $user): string
    {
        return hash('sha256', (string) $user->password);
    }

    private function limitKey(User $user, int $seconds): string
    {
        return "two-factor|{$user->getKey()}|{$seconds}";
    }
}
