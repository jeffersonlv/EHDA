<?php

namespace App\Console\Commands;

use App\Enums\CompanyStatus;
use App\Models\Company;
use App\Services\Plans\PlanService;
use App\Services\Platform\CompanyManager;
use Illuminate\Console\Command;

/**
 * RA3 revista (A04a): empresa com past_due além da tolerância de 10 dias é suspensa pelo mecanismo do /admin.
 * Só suspende. Reativar é ação do admin da plataforma ou, no A04b, o pagamento confirmado por webhook.
 * Empresas já suspensas por outro motivo não são tocadas.
 */
class SuspendOverdueCompanies extends Command
{
    protected $signature = 'ehda:suspend-overdue-companies';

    protected $description = 'Suspende empresas com pagamento em atraso além da tolerância do plano';

    public function handle(CompanyManager $manager, PlanService $plans): int
    {
        $suspended = 0;

        Company::query()->where('status', CompanyStatus::Active->value)->each(function (Company $company) use ($manager, $plans, &$suspended) {
            if ($plans->resolve($company)['suspended']) {
                $manager->setStatus($company, CompanyStatus::Suspended);
                $suspended++;
            }
        });

        $this->info("Empresas suspensas por atraso: {$suspended}");

        return self::SUCCESS;
    }
}
