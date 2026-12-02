<?php

namespace App\Services\Platform;

use App\Enums\CompanyStatus;
use App\Models\AuditLog;
use App\Models\Company;
use App\Services\SessionTerminator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Edição e suspensão de empresas pela plataforma (M6b, 5.4). O CNPJ nunca muda e a empresa nunca é excluída (D8, D9).
 */
class CompanyManager
{
    public function __construct(private readonly SessionTerminator $sessions) {}

    public function update(Company $company, string $name, string $legalName): void
    {
        DB::transaction(function () use ($company, $name, $legalName) {
            $before = ['name' => $company->name, 'legal_name' => $company->legal_name];

            $company->fill(['name' => $name, 'legal_name' => $legalName])->save();

            AuditLog::record('platform.company_updated', $company, ['before' => $before, 'after' => ['name' => $name, 'legal_name' => $legalName]]);
        });
    }

    /**
     * Suspender encerra as sessões de todos os usuários da empresa; reativar não restaura sessões.
     */
    public function setStatus(Company $company, CompanyStatus $status): void
    {
        if ($company->status === $status) {
            return;
        }

        DB::transaction(function () use ($company, $status) {
            $company->forceFill(['status' => $status])->save();

            if ($status === CompanyStatus::Suspended) {
                // REV8-04: reativar a empresa não ressuscita cookies "Manter conectado".
                foreach (DB::table('users')->where('company_id', $company->getKey())->pluck('id') as $id) {
                    DB::table('users')->where('id', $id)->update(['remember_token' => Str::random(60), 'remember_issued_at' => null]);
                }
            }

            AuditLog::record($status === CompanyStatus::Suspended ? 'platform.company_suspended' : 'platform.company_reactivated', $company);
        });

        if ($status === CompanyStatus::Suspended) {
            $this->sessions->terminateCompany($company->getKey());
        }
    }
}
