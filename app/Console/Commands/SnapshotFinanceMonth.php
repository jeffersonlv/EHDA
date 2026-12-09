<?php

namespace App\Console\Commands;

use App\Models\FinanceSnapshot;
use App\Services\Finance\FinanceReport;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * RF6: grava a fotografia de um mês fechado, uma única vez (idempotente). Roda no dia 1 pelo agendador.
 * Alertas (RF15) ficam só em log enquanto FINANCE_ALERTS_MAIL=false.
 */
class SnapshotFinanceMonth extends Command
{
    protected $signature = 'ehda:finance-snapshot {month? : Mês fechado (YYYY-MM); padrão: o mês anterior}';

    protected $description = 'Grava a fotografia mensal do financeiro da plataforma';

    public function handle(FinanceReport $report): int
    {
        $month = $this->argument('month') ?? CarbonImmutable::now('UTC')->subMonthNoOverflow()->format('Y-m');

        if (! preg_match('/^\d{4}-\d{2}$/', (string) $month)) {
            $this->error('Mês inválido. Use YYYY-MM.');

            return self::FAILURE;
        }

        if (FinanceSnapshot::query()->where('month', $month.'-01')->exists()) {
            $this->info("Fotografia de {$month} já existe; nada a fazer.");

            return self::SUCCESS;
        }

        $data = $report->compute($month);

        FinanceSnapshot::query()->create(['month' => $month.'-01', 'data' => $data, 'created_at' => now()]);

        $churnLimit = (int) config('finance.alert_churn_bp', 500);

        if ($data['churn_mrr_bp'] >= $churnLimit) {
            Log::channel(config('logging.default'))->warning('finance-alert: churn de MRR acima do limite', ['month' => $month, 'churn_mrr_bp' => $data['churn_mrr_bp'], 'limit_bp' => $churnLimit, 'mail' => (bool) config('finance.alerts_mail')]);
        }

        $this->info("Fotografia de {$month} gravada.");

        return self::SUCCESS;
    }
}
