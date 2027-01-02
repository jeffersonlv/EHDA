<?php

namespace App\Services\TwoFactor;

use App\Models\TwoFactorCredential;
use App\Models\User;
use App\Services\SessionTerminator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/**
 * Liga, confere e desliga o código do login de um usuário (ADR-0029).
 */
class TwoFactorService
{
    /** Intervalos de 30 s aceitos antes e depois do atual, para relógios fora de hora. */
    private const WINDOW = 1;

    public function __construct(
        private readonly Google2FA $totp,
        private readonly SessionTerminator $sessions,
    ) {}

    /**
     * Gera um segredo que só passa a valer depois de confirmado. Não mexe em quem já ativou.
     */
    public function start(User $user): void
    {
        DB::transaction(function () use ($user) {
            if (TwoFactorCredential::activeFor($user) !== null) {
                return;
            }

            $this->disable($user);
            TwoFactorCredential::query()->create([
                'user_id' => $user->getKey(),
                'secret' => $this->totp->generateSecretKey(),
            ]);
        });
    }

    /**
     * Ativa o código. Os outros aparelhos saem: todos precisam passar pelas duas etapas.
     *
     * @return list<string>|null os códigos de reserva, ou nulo se o código não confere
     */
    public function confirm(User $user, #[\SensitiveParameter] string $code, string $currentSessionId): ?array
    {
        return DB::transaction(function () use ($user, $code, $currentSessionId) {
            // Com trava: num toque duplo, só o primeiro envio ativa e gera os códigos.
            $pending = TwoFactorCredential::query()->whereKey(TwoFactorCredential::pendingFor($user)?->getKey())
                ->whereNull('confirmed_at')->lockForUpdate()->first();

            if ($pending === null || ! $this->matchesApp($pending, $code)) {
                return null;
            }

            $pending->update(['confirmed_at' => now()]);
            $user->forceFill(['remember_token' => Str::random(60)])->saveQuietly();
            $this->sessions->terminateOthers($user, $currentSessionId);

            return $this->newRecoveryCodes($pending);
        });
    }

    /**
     * Aceita o código do aplicativo ou um de reserva; nenhum vale duas vezes.
     */
    public function accepts(User $user, #[\SensitiveParameter] string $code): bool
    {
        return DB::transaction(function () use ($user, $code) {
            $credential = TwoFactorCredential::query()->where('user_id', $user->getKey())
                ->whereNotNull('confirmed_at')->lockForUpdate()->first();

            return $credential !== null
                && ($this->matchesApp($credential, $code) || $this->spendsRecoveryCode($credential, $code));
        });
    }

    /**
     * @return list<string>
     */
    public function newRecoveryCodes(TwoFactorCredential $credential): array
    {
        $codes = RecoveryCodes::generate();
        $credential->update(['recovery_codes' => $codes]);

        return $codes;
    }

    public function disable(User $user): bool
    {
        return TwoFactorCredential::query()->where('user_id', $user->getKey())->delete() > 0;
    }

    private function matchesApp(TwoFactorCredential $credential, string $code): bool
    {
        $code = (string) preg_replace('/\s+/', '', $code);

        if (preg_match('/^\d{6}$/D', $code) !== 1) {
            return false;
        }

        $now = intdiv(now()->getTimestamp(), $this->totp->getKeyRegeneration());
        $step = $this->totp->verifyKeyNewer($credential->secret, $code, $credential->last_used_step, self::WINDOW, $now);

        if ($step === false) {
            return false;
        }

        $credential->update(['last_used_step' => $step]);

        return true;
    }

    private function spendsRecoveryCode(TwoFactorCredential $credential, string $code): bool
    {
        $remaining = RecoveryCodes::spend($credential->recovery_codes ?? [], $code);

        if ($remaining === null) {
            return false;
        }

        $credential->update(['recovery_codes' => $remaining]);

        return true;
    }
}
