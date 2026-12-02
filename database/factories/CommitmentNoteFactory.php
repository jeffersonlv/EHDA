<?php

namespace Database\Factories;

use App\Models\CommitmentNote;
use App\Models\Tender;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Nota de empenho (M5a). `amount` fica 0: o valor real é a soma dos itens, gravada pelo serviço (R3).
 *
 * @extends Factory<CommitmentNote>
 */
class CommitmentNoteFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tender_id' => Tender::factory(),
            'company_id' => fn (array $attributes) => Tender::withoutGlobalScopes()->findOrFail($attributes['tender_id'])->company_id,
            'number' => fake()->unique()->numerify('2026NE######'),
            'issued_at' => now()->toDateString(),
            'amount' => '0.00',
        ];
    }

    public function forTender(Tender $tender): static
    {
        return $this->state(['tender_id' => $tender->getKey(), 'company_id' => $tender->company_id]);
    }
}
