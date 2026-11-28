<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\Supplier;
use App\Support\Cnpj;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Supplier>
 */
class SupplierFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->unique()->company();

        return [
            'company_id' => Company::factory(),
            'name' => $name,
            'legal_name' => $name.' Ltda',
            'cnpj' => CompanyFactory::cnpj(),
            'active' => true,
        ];
    }

    /**
     * CNPJ alfanumérico válido (P8 do M0).
     */
    public function alphanumericCnpj(): static
    {
        return $this->state(function () {
            $base = strtoupper(fake()->unique()->bothify('??###???0001'));

            return ['cnpj' => $base.Cnpj::checkDigits($base)];
        });
    }

    public function inactive(): static
    {
        return $this->state(['active' => false]);
    }
}
