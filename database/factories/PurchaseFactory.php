<?php

namespace Database\Factories;

use App\Models\CommitmentNoteItem;
use App\Models\Purchase;
use App\Models\Supplier;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Compra de um item de empenho (M5b). Por padrão cria o item de empenho e um fornecedor da mesma empresa.
 * `delivery_due_at` segue a regra do serviço (data da compra + prazo). Margens nunca são gravadas.
 *
 * @extends Factory<Purchase>
 */
class PurchaseFactory extends Factory
{
    public function definition(): array
    {
        return [
            'commitment_note_item_id' => CommitmentNoteItem::factory(),
            'company_id' => fn (array $a) => CommitmentNoteItem::withoutGlobalScopes()->findOrFail($a['commitment_note_item_id'])->company_id,
            'supplier_id' => fn (array $a) => Supplier::factory()->create(['company_id' => $a['company_id']])->getKey(),
            'quote_id' => null,
            'purchased_at' => '2026-10-05',
            'unit_cost' => '29.50',
            'freight' => '850.00',
            'delivery_days' => 10,
            'delivery_due_at' => fn (array $a) => $a['delivery_days'] === null ? null : date('Y-m-d', strtotime($a['purchased_at'].' +'.$a['delivery_days'].' days')),
            'estimated_tax_pct' => '8.50',
        ];
    }

    public function forItem(CommitmentNoteItem $item): static
    {
        return $this->state(['commitment_note_item_id' => $item->getKey(), 'company_id' => $item->company_id]);
    }

    public function forSupplier(Supplier $supplier): static
    {
        return $this->state(['supplier_id' => $supplier->getKey(), 'company_id' => $supplier->company_id]);
    }
}
