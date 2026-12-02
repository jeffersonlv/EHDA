<?php

namespace App\Services\Settings;

use App\Models\Company;
use App\Models\Role;
use App\Services\Permissions\PermissionManager;
use Illuminate\Support\Facades\DB;

/**
 * Perfil + matriz na mesma transação do request (M6b, 5.1). Escreve sempre pelo PermissionManager.
 */
class RoleService
{
    public function __construct(private readonly PermissionManager $permissions) {}

    /**
     * @param  array<string, list<string>>  $matrix
     */
    public function create(Company $company, string $name, ?string $description, array $matrix): Role
    {
        return DB::transaction(function () use ($company, $name, $description, $matrix) {
            $role = $this->permissions->createRole($company, $name, $description);
            $this->permissions->syncRolePermissions($role, $matrix);

            return $role;
        });
    }

    /**
     * @param  array<string, list<string>>  $matrix
     */
    public function update(Role $role, string $name, ?string $description, array $matrix): void
    {
        DB::transaction(function () use ($role, $name, $description, $matrix) {
            $this->permissions->updateRole($role, $name, $description);
            $this->permissions->syncRolePermissions($role, $matrix);
        });
    }
}
