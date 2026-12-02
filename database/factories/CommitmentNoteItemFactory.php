<?php

namespace Database\Factories;

use App\Enums\TenderItemResult;
use App\Models\CommitmentNote;
use App\Models\CommitmentNoteItem;
use App\Models\TenderItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Item de nota de empenho (M5a): por padrão cria um item VENCIDO do mesmo edital e da mesma empresa da nota.
 *
 * @extends Factory<CommitmentNoteItem>
 */
class CommitmentNoteItemFactory extends Factory
{
    public function definition(): array
    {
        return [
            'commitment_note_id' => CommitmentNote::factory(),
            'company_id' => fn (array $attributes) => CommitmentNote::withoutGlobalScopes()->findOrFail($attributes['commitment_note_id'])->company_id,
            'tender_item_id' => function (array $attributes) {
                $note = CommitmentNote::withoutGlobalScopes()->findOrFail($attributes['commitment_note_id']);

                return TenderItem::factory()->result(TenderItemResult::Won)
                    ->create(['tender_id' => $note->tender_id, 'company_id' => $note->company_id])->getKey();
            },
            'quantity' => '1.000',
            'unit_price' => '10.00',
        ];
    }

    public function forNote(CommitmentNote $note): static
    {
        return $this->state(['commitment_note_id' => $note->getKey(), 'company_id' => $note->company_id]);
    }
}
