<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * Por padrão: usuário ativo de uma empresa nova, com o perfil Operador.
 *
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'role_id' => fn (array $attributes) => self::roleOf($attributes['company_id'], admin: false),
            'is_platform_admin' => false,
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('Password!123'),
            'active' => true,
            'remember_token' => null,
        ];
    }

    /**
     * Perfil Admin do sistema da empresa.
     */
    public function companyAdmin(): static
    {
        return $this->state([
            'role_id' => fn (array $attributes) => self::roleOf($attributes['company_id'], admin: true),
        ]);
    }

    public function withRole(Role $role): static
    {
        return $this->state(['company_id' => $role->company_id, 'role_id' => $role->getKey()]);
    }

    public function platformAdmin(): static
    {
        return $this->state(['company_id' => null, 'role_id' => null, 'is_platform_admin' => true]);
    }

    public function inactive(): static
    {
        return $this->state(['active' => false]);
    }

    /**
     * Perfil padrão da empresa: Admin do sistema ou Operador.
     */
    private static function roleOf(int|Company|null $company, bool $admin): ?int
    {
        if ($company === null) {
            return null;
        }

        $companyId = $company instanceof Company ? $company->getKey() : $company;
        $roles = Role::withoutGlobalScope('company')->where('company_id', $companyId);

        return $admin
            ? $roles->where('is_system_admin', true)->value('id')
            : $roles->where('name', __('permissions.default_roles.operator.name'))->value('id');
    }
}
