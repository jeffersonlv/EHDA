<?php

namespace Database\Factories;

use App\Enums\ProductType;
use App\Models\Company;
use App\Models\Product;
use App\Models\Segment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Produto com segmento da mesma empresa.
 *
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'segment_id' => fn (array $attributes) => Segment::factory()->create(['company_id' => $attributes['company_id']])->getKey(),
            'name' => 'Produto '.fake()->unique()->numerify('#####'),
            'type' => ProductType::Product,
            'unit' => 'Unidade',
            'description' => null,
            'specification' => null,
        ];
    }

    public function service(): static
    {
        return $this->state(['type' => ProductType::Service, 'unit' => 'Serviço']);
    }

    public function inSegment(Segment $segment): static
    {
        return $this->state(['company_id' => $segment->company_id, 'segment_id' => $segment->getKey()]);
    }
}
