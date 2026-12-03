<?php

namespace App\Services\Digest;

use App\Enums\CompanyStatus;
use App\Jobs\SendDailyDigest;
use App\Models\Company;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Quem recebe o resumo agora (A03b). Roda a cada minuto pelo cron: só olha empresas ativas cuja hora local está na janela
 * [hora do resumo, hora + 3h) e reserva o dia do usuário com UMA atualização condicional (digest_sent_on < data local):
 * duas execuções simultâneas ou repetidas nunca reservam o mesmo usuário no mesmo dia.
 */
class DigestScheduler
{
    public const WINDOW_HOURS = 3;

    public static function mailerReady(): bool
    {
        return config('mail.default') !== 'log';
    }

    /**
     * Usuário ativo, de empresa ativa, que ligou o resumo.
     */
    public static function eligible(User $user): bool
    {
        return $user->digest_enabled && $user->email !== '' && $user->canSignIn() && ! $user->isPlatformAdmin();
    }

    /**
     * Reserva e enfileira o resumo de quem está na janela. Devolve quantos foram enfileirados.
     */
    public function dispatchDue(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now('UTC');
        $hour = (int) config('ehda.digest.hour', 8);
        $queued = 0;

        Company::query()->where('status', CompanyStatus::Active->value)->each(function (Company $company) use ($now, $hour, &$queued) {
            $local = $now->setTimezone($company->timezone());

            if ($local->hour < $hour || $local->hour >= $hour + self::WINDOW_HOURS) {
                return;
            }

            $date = $local->toDateString();

            User::query()->where('company_id', $company->getKey())->where('active', true)->where('digest_enabled', true)
                ->where(fn (Builder $q) => $q->whereNull('digest_sent_on')->orWhere('digest_sent_on', '<', $date))
                ->each(function (User $user) use ($date, &$queued) {
                    if ($this->claim($user, $date)) {
                        SendDailyDigest::dispatch($user->getKey());
                        $queued++;
                    }
                });
        });

        return $queued;
    }

    private function claim(User $user, string $date): bool
    {
        return User::query()->whereKey($user->getKey())
            ->where(fn (Builder $q) => $q->whereNull('digest_sent_on')->orWhere('digest_sent_on', '<', $date))
            ->update(['digest_sent_on' => $date]) === 1;
    }
}
