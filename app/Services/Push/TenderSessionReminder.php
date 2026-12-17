<?php

namespace App\Services\Push;

use App\Enums\CompanyStatus;
use App\Enums\TenderStatus;
use App\Models\Company;
use App\Models\Tender;
use App\Models\TenderPushReminder;
use App\Models\User;
use App\Notifications\TenderSessionSoon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Avisa quem tem Web Push ligado quando a sessão de um edital da PRÓPRIA empresa está próxima (ADR-0021).
 *
 * Roda a cada minuto pelo cron, empresa por empresa (forCompany, sem usuário logado). O edital entra na janela
 * [agora, agora + lead_hours]; cada par edital × usuário recebe UM aviso, garantido pela chave única de
 * tender_push_reminders. Quem não ligou o aviso no navegador (sem inscrição) não recebe nada.
 */
class TenderSessionReminder
{
    public static function enabled(): bool
    {
        return (bool) config('webpush.vapid.public_key') && (bool) config('webpush.vapid.private_key');
    }

    public function dispatchDue(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now('UTC');
        $until = $now->addHours((int) config('ehda.push.lead_hours', 2));
        $sent = 0;

        Company::query()->where('status', CompanyStatus::Active->value)->each(function (Company $company) use ($now, $until, &$sent) {
            Tender::query()->forCompany($company)
                ->where('status', TenderStatus::Scheduled->value)
                ->whereBetween('session_at', [$now, $until])
                ->with('publicBody')
                ->each(function (Tender $tender) use ($company, &$sent) {
                    $sent += $this->remindUsers($company, $tender);
                });
        });

        return $sent;
    }

    private function remindUsers(Company $company, Tender $tender): int
    {
        $sent = 0;
        $label = $tender->localSessionAt($company)->format('d/m/Y H:i');

        User::query()->where('company_id', $company->getKey())->where('active', true)
            ->whereHas('pushSubscriptions')
            ->each(function (User $user) use ($company, $tender, $label, &$sent) {
                if ($user->isPlatformAdmin() || ! $this->claim($company, $tender, $user)) {
                    return;
                }

                try {
                    $user->notify(new TenderSessionSoon($tender, $label));
                    $sent++;
                } catch (Throwable $e) {
                    // Sem aviso enfileirado não há lembrete: libera o par para a próxima execução tentar de novo.
                    TenderPushReminder::query()->forCompany($company)->where('tender_id', $tender->getKey())->where('user_id', $user->getKey())->delete();
                    Log::warning('Aviso de sessão não enfileirado', ['tender_id' => $tender->getKey(), 'user_id' => $user->getKey(), 'error' => class_basename($e)]);
                }
            });

        return $sent;
    }

    /**
     * Reserva o par edital × usuário. Devolve false se o aviso já foi reservado ou enviado.
     */
    private function claim(Company $company, Tender $tender, User $user): bool
    {
        return DB::transaction(function () use ($company, $tender, $user) {
            $exists = TenderPushReminder::query()->forCompany($company)->where('tender_id', $tender->getKey())->where('user_id', $user->getKey())->exists();

            if ($exists) {
                return false;
            }

            // company_id nunca entra por atribuição em massa (BelongsToCompany): é gravado explicitamente.
            $reminder = new TenderPushReminder(['tender_id' => $tender->getKey(), 'user_id' => $user->getKey(), 'sent_at' => CarbonImmutable::now('UTC')]);
            $reminder->company_id = $company->getKey();
            $reminder->save();

            return true;
        });
    }
}
