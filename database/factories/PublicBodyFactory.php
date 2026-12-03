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
        ];
    }
}
