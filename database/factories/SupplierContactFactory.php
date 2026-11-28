<?php

namespace Database\Factories;

use App\Models\Supplier;
use App\Models\SupplierContact;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Contato com company_id igual ao do fornecedor.
 *
 * @extends Factory<SupplierContact>
 */
class SupplierContactFactory extends Factory
{
    public function definition(): array
    {
        return [
            'supplier_id' => Supplier::factory(),
            'company_id' => fn (array $attributes) => Supplier::withoutGlobalScopes()->findOrFail($attributes['supplier_id'])->company_id,
            'name' => fake()->name(),
            'phone' => '(51) 3221-'.fake()->numerify('####'),
            'mobile' => '(51) 99812-'.fake()->numerify('####'),
            'email' => fake()->unique()->safeEmail(),
            'is_primary' => false,
        ];
    }

    public function primary(): static
    {
        return $this->state(['is_primary' => true]);
    }
}
