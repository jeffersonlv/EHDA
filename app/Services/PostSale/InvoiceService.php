<?php

namespace App\Services\PostSale;

use App\Models\CommitmentNote;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Nota fiscal do empenho (A03a, plano M5 2.7). Em transação, com o empenho travado (1:1; a segunda gravação edita).
 * Os invoice_items são criados para TODAS as linhas do empenho com amount = R2 no momento do registro (o empenho fica
 * travado depois, CommitmentNoteService). O tributo real por item só muda quando a chave `items` vem na entrada
 * (a borda a descarta para quem não vê "Margens", e o valor gravado fica).
 */
class InvoiceService
{
    public function __construct(private readonly AuditLogger $audit, private readonly AttachmentService $attachments) {}

    /**
     * @param  array{number: string, issued_at: string, amount: string, items?: list<array{commitment_note_item: string, tax_pct: ?string}>}  $data  decimais canônicos
     */
    public function save(CommitmentNote $note, array $data, User $user): Invoice
    {
        try {
            return DB::transaction(fn () => $this->persist($note, $data, $user));
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['number' => __('post_sale.invoice.already')]);
        }
    }

    public function delete(Invoice $invoice): void
    {
        $path = null;

        DB::transaction(function () use ($invoice, &$path) {
            // O caminho é lido com a linha travada: um envio simultâneo não deixa arquivo órfão.
            $path = Invoice::query()->whereKey($invoice->getKey())->lockForUpdate()->value('attachment_path');
            $before = $this->itemsOf($invoice);
            $this->audit->log('invoices.items_synced', $invoice, ['before' => $before, 'after' => []]);
            $invoice->items()->delete();
            $invoice->delete();
        });

        // A03b: o arquivo anexado (PDF/XML) sai do disco depois do commit.
        $this->attachments->discardOf($path);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function persist(CommitmentNote $note, array $data, User $user): Invoice
    {
        $note = CommitmentNote::query()->whereKey($note->getKey())->lockForUpdate()->first()
            ?? throw ValidationException::withMessages(['number' => __('post_sale.validation.note_gone')]);
        $lines = $note->items()->with('tenderItem:id,uuid,number')->get();
        $invoice = Invoice::query()->where('commitment_note_id', $note->getKey())->first() ?? new Invoice;
        $before = $invoice->exists ? $this->itemsOf($invoice) : [];

        $taxByLine = null;

        if (array_key_exists('items', $data)) {
            $taxByLine = [];
            $uuids = $lines->pluck('uuid')->all();

            foreach ($data['items'] as $row) {
                if (! in_array($row['commitment_note_item'], $uuids, true)) {
                    throw ValidationException::withMessages(['items' => __('post_sale.invoice.items_invalid')]);
                }

                $taxByLine[$row['commitment_note_item']] = ($row['tax_pct'] ?? '') === '' ? null : $row['tax_pct'];
            }
        }

        $invoice->fill(['number' => $data['number'], 'issued_at' => $data['issued_at'], 'amount' => $data['amount']]);
        $invoice->updated_by = $user->getKey();

        if (! $invoice->exists) {
            $invoice->forceFill(['commitment_note_id' => $note->getKey(), 'created_by' => $user->getKey()]);
        }

        $invoice->save();
        $existing = $invoice->items()->get()->keyBy('commitment_note_item_id');

        foreach ($lines as $line) {
            $row = $existing->get($line->getKey()) ?? new InvoiceItem;

            if (! $row->exists) {
                $cents = $line->saleCents() ?? throw ValidationException::withMessages(['amount' => __('post_sale.validation.amount_out_of_range')]);
                $row->forceFill(['invoice_id' => $invoice->getKey(), 'commitment_note_item_id' => $line->getKey(), 'amount' => Money::fromCents($cents), 'tax_pct' => null]);
            }

            if ($taxByLine !== null && array_key_exists($line->uuid, $taxByLine)) {
                $row->tax_pct = $taxByLine[$line->uuid];
            }

            $row->save();
        }

        $after = $this->itemsOf($invoice->unsetRelation('items'));

        if ($before !== $after) {
            $this->audit->log('invoices.items_synced', $invoice, ['before' => $before, 'after' => $after]);
        }

        return $invoice;
    }

    /**
     * Itens para a auditoria: nº do item, valor e tributo real (a auditoria registra os valores; a tela de auditoria do M6 respeita "Margens").
     *
     * @return list<array{item: int, amount: string, tax_pct: ?string}>
     */
    private function itemsOf(Invoice $invoice): array
    {
        return $invoice->items()->with('commitmentNoteItem.tenderItem:id,number')->get()
            ->map(fn (InvoiceItem $i) => ['item' => $i->commitmentNoteItem->tenderItem->number, 'amount' => (string) $i->amount, 'tax_pct' => $i->tax_pct === null ? null : (string) $i->tax_pct])
            ->sortBy('item')->values()->all();
    }
}
