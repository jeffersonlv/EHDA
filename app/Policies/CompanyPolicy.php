<?php

namespace App\Policies;

use App\Models\Company;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Empresa (tenant). Própria empresa: pode ver; outra: 404. Edição (tela Configurações) no M6.
 */
class CompanyPolicy
{
    public function view(User $user, Company $company): Response
    {
        return $user->belongsToCompanyId($company->getKey()) ? Response::allow() : Response::denyAsNotFound();
    }
}
