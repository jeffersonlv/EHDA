<?php

namespace Database\Factories;

use App\Enums\CompanyStatus;
use App\Models\Company;
use App\Services\Permissions\DefaultRoles;
use App\Support\Cnpj;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Company>
 */
class CompanyFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->company();

        return [
            'name' => $name,
            'legal_name' => $name.' Ltda',
            'cnpj' => self::cnpj(),
            'status' => CompanyStatus::Active,
            'settings' => ['timezone' => 'America/Sao_Paulo'],
        ];
    }

    /**
     * Toda empresa nasce com os perfis padrão (Admin, Gestor, Operador), como no comando.
     */
    public function configure(): static
    {
        return $this->afterCreating(fn (Company $company) => app(DefaultRoles::class)->ensureFor($company));
    }

    public function suspended(): static
    {
        return $this->state(['status' => CompanyStatus::Suspended]);
    }

    /**
     * CNPJ numérico válido (dígitos verificadores corretos).
     */
    public static function cnpj(): string
    {
        $base = fake()->unique()->numerify('########0001');

        return $base.Cnpj::checkDigits($base);
    }
}
