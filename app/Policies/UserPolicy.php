<?php

namespace App\Policies;

use App\Enums\Module;
use App\Policies\Concerns\ManagedByCompanyAdmin;
use LogicException;

/**
 * Usuários da empresa (telas no M6, SEC-04). Usuário de outra empresa → 404 (a rota
 * também resolve {user} só dentro da empresa: User::resolveRouteBinding); da própria
 * empresa sem perfil Admin → 403. Rotas com {user} sempre usam esta policy.
 */
class UserPolicy extends CompanyScopedPolicy
{
    use ManagedByCompanyAdmin;

    protected function module(): Module
    {
        throw new LogicException('Usuários ficam fora da matriz de módulos.');
    }
}
