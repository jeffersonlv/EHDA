<?php

namespace App\Policies;

use App\Models\Company;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Empresa (tenant). Própria empresa: pode ver; outra: 404. Criar, editar nome e suspender
 * são só do administrador da plataforma (M6b, 5.4); os demais recebem 404 (não revela a área).
 * Ajustes da própria empresa (fuso, alertas) passam pelo Gate "manage-company".
 */
class CompanyPolicy
{
    public function view(User $user, Company $company): Response
    {
        return $user->belongsToCompanyId($company->getKey()) ? Response::allow() : Response::denyAsNotFound();
    }

    public function viewAny(User $user): Response
    {
        return $this->platform($user);
    }

    public function create(User $user): Response
    {
        return $this->platform($user);
    }

    public function update(User $user, Company $company): Response
    {
        return $this->platform($user);
    }

    public function suspend(User $user, Company $company): Response
    {
        return $this->platform($user);
    }

    private function platform(User $user): Response
    {
        return $user->isPlatformAdmin() && $user->canSignIn() ? Response::allow() : Response::denyAsNotFound();
    }
}
