<?php

use App\Models\Company;
use App\Models\Role;
use App\Models\User;
use App\Services\Permissions\DefaultRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/**
 * Usuário de empresa com um perfil padrão ('admin', 'manager' ou 'operator').
 * Crie todos os registros de outras empresas ANTES de actingAs(): com usuário
 * autenticado, a trait BelongsToCompany recusa gravar em outra empresa.
 */
function memberFor(?Company $company = null, string $role = 'operator', array $attributes = []): User
{
    $company ??= Company::factory()->create();

    return User::factory()->withRole(roleOf($company, $role))->create($attributes);
}

function companyAdminFor(?Company $company = null, array $attributes = []): User
{
    return memberFor($company, 'admin', $attributes);
}

function platformAdmin(array $attributes = []): User
{
    return User::factory()->platformAdmin()->create($attributes);
}

function roleOf(Company $company, string $role): Role
{
    return DefaultRoles::find($company, $role) ?? throw new RuntimeException("Perfil padrão {$role} ausente.");
}
