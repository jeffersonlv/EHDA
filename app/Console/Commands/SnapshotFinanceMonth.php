<?php

namespace App\Console\Commands;

use App\Mail\FinanceAlert;
use App\Models\FinanceSnapshot;
use App\Models\User;
use App\Services\Finance\FinanceReport;
use App\Support\Finance\Money;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * RF6: grava a fotografia de um mês fechado, uma única vez (idempotente). Roda no dia 1 pelo agendador.
 * Alertas (RF15): sempre no log; por e-mail só para admins com o switch ligado.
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
            $lines = [__('finance.alerts.churn', ['month' => $month, 'rate' => Money::percentBp((int) $data['churn_mrr_bp'])])];
            Log::warning('finance-alert: churn de MRR acima do limite', ['month' => $month, 'churn_mrr_bp' => $data['churn_mrr_bp'], 'limit_bp' => $churnLimit]);

            User::query()->where('is_platform_admin', true)->where('finance_alerts_mail', true)->get()
                ->each(fn (User $admin) => Mail::to($admin->email)->send(new FinanceAlert($lines)));
        }

        $this->info("Fotografia de {$month} gravada.");

        return self::SUCCESS;
    }
}
