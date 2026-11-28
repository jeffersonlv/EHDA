<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\Segment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Segment>
 */
class SegmentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'name' => 'Segmento '.fake()->unique()->numerify('####'),
        ];
    }
}
