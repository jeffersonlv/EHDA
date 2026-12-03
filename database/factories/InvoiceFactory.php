<?php

namespace Database\Factories;

use App\Models\CommitmentNote;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Nota fiscal de um empenho (A03a). `forNote` cria os itens da NF a partir das linhas do empenho (valor = R2);
 * `withTax` informa o mesmo tributo real em todos. Margens nunca são gravadas.
 *
 * @extends Factory<Invoice>
 */
class InvoiceFactory extends Factory
{
    public function definition(): array
    {
        return [
            'commitment_note_id' => CommitmentNote::factory(),
            'company_id' => fn (array $a) => CommitmentNote::withoutGlobalScopes()->findOrFail($a['commitment_note_id'])->company_id,
            'number' => 'NF-'.fake()->unique()->numerify('######'),
            'issued_at' => '2026-10-20',
            'amount' => fn (array $a) => CommitmentNote::withoutGlobalScopes()->findOrFail($a['commitment_note_id'])->amount,
        ];
    }

    public function forNote(CommitmentNote $note): static
    {
        // O valor da NF acompanha a soma das linhas do empenho (a nota de fábrica guarda 0,00; o serviço é quem soma).
        $total = fn () => number_format(CommitmentNote::withoutGlobalScopes()->findOrFail($note->getKey())->items()->withoutGlobalScopes()->get()->sum(fn ($l) => (int) $l->saleCents()) / 100, 2, '.', '');

        return $this->state(fn () => ['commitment_note_id' => $note->getKey(), 'company_id' => $note->company_id, 'amount' => $total()])
            ->afterCreating(function (Invoice $invoice) use ($note) {
                foreach (CommitmentNote::withoutGlobalScopes()->findOrFail($note->getKey())->items()->withoutGlobalScopes()->get() as $line) {
                    $row = new InvoiceItem;
                    $row->forceFill([
                        'company_id' => $invoice->company_id, 'invoice_id' => $invoice->getKey(), 'commitment_note_item_id' => $line->getKey(),
                        'amount' => number_format(((int) $line->saleCents()) / 100, 2, '.', ''), 'tax_pct' => null,
                    ])->save();
                }
            });
    }

    public function withTax(string $pct): static
    {
        return $this->afterCreating(fn (Invoice $invoice) => InvoiceItem::withoutGlobalScopes()->where('invoice_id', $invoice->getKey())->update(['tax_pct' => $pct]));
    }
}
