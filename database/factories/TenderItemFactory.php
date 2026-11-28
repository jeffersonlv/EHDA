<?php

namespace Database\Factories;

use App\Enums\TenderItemResult;
use App\Models\Product;
use App\Models\Tender;
use App\Models\TenderItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Item de edital com produto da mesma empresa do edital.
 *
 * @extends Factory<TenderItem>
 */
class TenderItemFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tender_id' => Tender::factory(),
            'company_id' => fn (array $attributes) => Tender::withoutGlobalScopes()->findOrFail($attributes['tender_id'])->company_id,
            'product_id' => fn (array $attributes) => Product::factory()->create(['company_id' => $attributes['company_id']])->getKey(),
            'number' => fake()->unique()->numberBetween(1, 9999),
            'unit' => 'Unidade',
            'quantity' => '10.000',
            'result' => TenderItemResult::Pending,
        ];
    }

    public function forTender(Tender $tender): static
    {
        return $this->state(['tender_id' => $tender->getKey(), 'company_id' => $tender->company_id]);
    }

    /**
     * Resultado informado (M5): preenche result_informed_* e, se venceu, posição e valores.
     */
    public function result(TenderItemResult $result): static
    {
        return $this->state(fn () => [
            'result' => $result,
            'position' => $result === TenderItemResult::Won ? 1 : ($result === TenderItemResult::Lost ? 2 : null),
            'awarded_unit_price' => $result === TenderItemResult::Won ? '12.50' : null,
            'awarded_total' => $result === TenderItemResult::Won ? '125.00' : null,
            'result_informed_at' => now(),
        ]);
    }
}
