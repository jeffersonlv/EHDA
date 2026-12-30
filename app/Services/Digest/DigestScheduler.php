<?php

namespace App\Services\Digest;

use App\Enums\CompanyStatus;
use App\Jobs\SendDailyDigest;
use App\Models\Company;
use App\Models\User;
use App\Services\Plans\PlanService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Quem recebe o resumo agora (A03b). Roda a cada minuto pelo cron: só olha empresas ativas cuja hora local está na janela
 * [hora do resumo, hora + 3h) e reserva o dia do usuário com UMA atualização condicional (digest_sent_on < data local):
 * duas execuções simultâneas ou repetidas nunca reservam o mesmo usuário no mesmo dia.
 */
class DigestScheduler
{
    public const WINDOW_HOURS = 3;

    /**
     * Só envia com um e-mail de verdade configurado. Na homologação de demonstração (DEMO_SEED) os usuários têm
     * endereços fictícios (.test): nada é enfileirado, para não tentar entregar e gerar erro de SMTP a cada minuto.
     */
    public static function mailerReady(): bool
    {
        return config('mail.default') !== 'log' && ! config('ehda.demo_seed');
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

            // RA16 (A04a): Silver não envia nada; Gold só na segunda-feira; Diamond e IA todo dia.
            $cadence = app(PlanService::class)->features($company, $now)->digest();

            if ($cadence === 'none' || ($cadence === 'weekly' && $local->dayOfWeekIso !== 1)) {
                return;
            }

            $date = $local->toDateString();
            $windowEnd = $local->setTime($hour + self::WINDOW_HOURS, 0)->getTimestamp();

            User::query()->where('company_id', $company->getKey())->where('active', true)->where('digest_enabled', true)
                ->where(fn (Builder $q) => $q->whereNull('digest_sent_on')->orWhere('digest_sent_on', '<', $date))
                ->each(function (User $user) use ($date, $windowEnd, &$queued) {
                    if (! $this->claim($user, $date)) {
                        return;
                    }

                    try {
                        SendDailyDigest::dispatch($user->getKey(), $date, $windowEnd);
                        $queued++;
                    } catch (Throwable $e) {
                        // REV12-01: sem tarefa não há resumo; devolve o dia para a próxima execução tentar de novo.
                        self::release($user->getKey(), $date);
                        Log::warning('Resumo diário não enfileirado', ['user_id' => $user->getKey(), 'error' => class_basename($e)]);
                    }
                });
        });

        return $queued;
    }

    /**
     * Devolve a reserva do dia (só se ainda for a daquela data): o resumo falhou e deve ser tentado de novo.
     */
    public static function release(int $userId, string $date): void
    {
        User::query()->whereKey($userId)->where('digest_sent_on', $date)->update(['digest_sent_on' => null]);
    }

    private function claim(User $user, string $date): bool
    {
        return User::query()->whereKey($user->getKey())
            ->where(fn (Builder $q) => $q->whereNull('digest_sent_on')->orWhere('digest_sent_on', '<', $date))
            ->update(['digest_sent_on' => $date]) === 1;
    }
}
