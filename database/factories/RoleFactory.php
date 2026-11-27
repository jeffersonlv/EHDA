<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\Role;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Perfil comum (não Admin do sistema), sem permissões.
 *
 * @extends Factory<Role>
 */
class RoleFactory extends Factory
{
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'name' => 'Perfil '.fake()->unique()->numerify('####'),
            'description' => null,
            'is_system_admin' => false,
        ];
    }
}
