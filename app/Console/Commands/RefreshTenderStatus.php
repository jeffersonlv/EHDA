<?php

namespace App\Console\Commands;

use App\Enums\TenderStatus;
use App\Models\Company;
use App\Models\Tender;
use App\Services\Tenders\TenderStatusUpdater;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * ADR-0004 (plano 3.5): marca como pendente o edital agendado cuja sessão chegou.
 *
 * Roda pelo cron a cada minuto, sem usuário logado: empresa por empresa com forCompany()
 * (sem remover o escopo global). Idempotente: só seleciona scheduled com sessão vencida, e o
 * TenderStatusUpdater só grava/audita se o status mudar. A comparação é em UTC (session_at
 * já é o instante absoluto); o fuso entra só na conversão da entrada (CompanyClock).
 */
class RefreshTenderStatus extends Command
{
    protected $signature = 'ehda:refresh-tender-status';

    protected $description = 'Marca como pendentes os editais agendados cuja sessão já ocorreu';

    public function handle(TenderStatusUpdater $updater): int
    {
        $now = CarbonImmutable::now('UTC');
        $changed = 0;

        foreach (Company::query()->select('id')->cursor() as $company) {
            Tender::query()->forCompany($company)
                ->where('status', TenderStatus::Scheduled->value)
                ->where('session_at', '<=', $now)
                ->select('id')
                ->chunkById(200, function (Collection $tenders) use ($company, $now, $updater, &$changed) {
                    foreach ($tenders as $candidate) {
                        try {
                            $changed += $this->refresh($company, (int) $candidate->id, $now, $updater) ? 1 : 0;
                        } catch (Throwable $e) {
                            Log::error('Falha ao atualizar o status do edital', ['tender_id' => $candidate->id, 'company_id' => $company->id, 'exception' => $e]);
                        }
                    }
                });
        }

        $this->info(__('tenders.job.output', ['count' => $changed]));

        return self::SUCCESS;
    }

    private function refresh(Company $company, int $id, CarbonImmutable $now, TenderStatusUpdater $updater): bool
    {
        return DB::transaction(function () use ($company, $id, $now, $updater) {
            // Trava e relê a condição: um usuário pode ter adiado a sessão no meio.
            $tender = Tender::query()->forCompany($company)
                ->whereKey($id)
                ->where('status', TenderStatus::Scheduled->value)
                ->where('session_at', '<=', $now)
                ->lockForUpdate()
                ->first();

            return $tender !== null && $updater->refresh($tender, $now, 'job');
        });
    }
}
