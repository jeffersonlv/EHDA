<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\PublicBody;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PublicBody>
 */
class PublicBodyFactory extends Factory
{
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'name' => 'Prefeitura de '.fake()->city(),
            'buying_unit' => 'Secretaria de '.fake()->randomElement(['Administração', 'Saúde', 'Educação', 'Obras']),
            'uasg' => fake()->unique()->numerify('######'),
        ];
    }
}
