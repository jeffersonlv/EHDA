<?php

namespace App\Services\PostSale;

use App\Enums\TenderItemResult;
use App\Models\CommitmentNote;
use App\Models\CommitmentNoteItem;
use App\Models\Tender;
use App\Models\TenderItem;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\DeletionGuard;
use App\Support\Money;
use App\Support\PostSale\AwardedTotal;
use App\Support\PostSale\CommitmentArithmetic;
use App\Support\PostSale\PostSaleException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Nota de empenho com itens (M5a, plano 2.7). Em transação, com os itens do edital travados (lockForUpdate)
 * para que duas gravações simultâneas não estourem a quantidade vencida (R13). O valor do empenho (R3) e o
 * valor de cada linha (R2) são sempre calculados aqui; nada disso vem do cliente.
 */
class CommitmentNoteService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly DeletionGuard $guard,
        private readonly AttachmentService $attachments,
    ) {}

    /**
     * @param  array{number: string, issued_at: string, items: list<array{tender_item: string, quantity: string, unit_price: string}>}  $data  decimais canônicos com ponto (a entrada pt-BR é lida só na borda, BrazilianNumber)
     * @return array{0: CommitmentNote, 1: list<string>} a nota e os avisos (preço diferente do adjudicado)
     */
    public function save(Tender $tender, ?CommitmentNote $note, array $data, User $user): array
    {
        try {
            return DB::transaction(fn () => $this->persist($tender, $note, $data, $user));
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['number' => __('post_sale.validation.number_taken')]);
        }
    }

    public function delete(CommitmentNote $note): void
    {
        $path = null;

        $this->guard->delete($note, beforeDelete: function (CommitmentNote $note) use (&$path) {
            // REV12-08: o caminho é lido dentro da transação, com a linha já travada (um envio concorrente não deixa órfão).
            $path = CommitmentNote::query()->whereKey($note->getKey())->value('attachment_path');
            $this->audit->log('commitment_notes.items_synced', $note, ['before' => $this->linesOf($note), 'after' => []]);
            $note->items()->delete();
        });

        // A03b: o PDF anexado sai do disco depois do commit (a exclusão bloqueada nunca chega aqui).
        $this->attachments->discardOf($path);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: CommitmentNote, 1: list<string>}
     */
    private function persist(Tender $tender, ?CommitmentNote $note, array $data, User $user): array
    {
        // Trava os itens do edital: a soma por item (R13) é lida e gravada sob a trava.
        $items = TenderItem::query()->where('tender_id', $tender->getKey())->orderBy('number')->lockForUpdate()->get()->keyBy('uuid');

        if (! $items->contains(fn (TenderItem $i) => $i->result === TenderItemResult::Won)) {
            throw ValidationException::withMessages(['items' => __('post_sale.validation.no_won_items')]);
        }

        // REV5-05: a nota é relida sob trava; se foi excluída em paralelo, erro de validação (não 500).
        if ($note?->exists) {
            $note = CommitmentNote::query()->where('tender_id', $tender->getKey())->whereKey($note->getKey())->lockForUpdate()->first()
                ?? throw ValidationException::withMessages(['number' => __('post_sale.validation.note_gone')]);
        }

        // A03a: depois da nota fiscal o empenho fica travado (os valores da NF são os do empenho no registro).
        if ($note?->exists && $note->invoice()->exists()) {
            throw ValidationException::withMessages(['number' => __('post_sale.validation.note_locked')]);
        }

        $rows = array_values($data['items']);
        // Uma consulta agrupada para todas as linhas (REV5-03).
        $committed = CommitmentNoteItem::quantitiesByItem($items->pluck('id')->all(), $note?->exists ? $note->getKey() : null);
        $lines = [];
        $warnings = [];
        $seen = [];

        foreach ($rows as $index => $row) {
            $uuid = (string) ($row['tender_item'] ?? '');
            $item = $items->get($uuid);

            // Item de outro edital, de outra empresa ou que não existe: mesma mensagem (não revela existência).
            if ($item === null || ! $item->isWon()) {
                throw ValidationException::withMessages(["items.{$index}.tender_item" => __('post_sale.validation.item_not_won')]);
            }

            if (isset($seen[$uuid])) {
                throw ValidationException::withMessages(["items.{$index}.tender_item" => __('post_sale.validation.item_repeated')]);
            }
            $seen[$uuid] = true;

            $quantity = (string) $row['quantity'];
            $price = (string) $row['unit_price'];
            $this->checkQuantity($item, $committed[$item->getKey()] ?? [], $quantity, $index);
            $cents = $this->checkValue($price, $quantity, $index);

            $lines[] = [
                'item' => $item,
                'quantity' => Money::fromMilli((int) Money::quantityToMilli($quantity)),
                'unit_price' => Money::fromCents((int) Money::scaled($price, 2)),
                'cents' => $cents,
            ];

            if ($item->awarded_unit_price !== null && Money::toCents((string) $item->awarded_unit_price) !== Money::scaled($price, 2)) {
                $warnings[] = __('post_sale.note.price_differs', ['number' => $item->number]);
            }
        }

        try {
            $amount = CommitmentArithmetic::noteAmount(array_column($lines, 'cents'));
        } catch (PostSaleException) {
            throw ValidationException::withMessages(['items' => __('post_sale.validation.amount_out_of_range')]);
        }

        $number = trim((string) $data['number']);
        $duplicate = CommitmentNote::query()->where('tender_id', $tender->getKey())->where('number', $number)
            ->when($note?->exists, fn ($q) => $q->whereKeyNot($note->getKey()))->exists();

        if ($duplicate) {
            throw ValidationException::withMessages(['number' => __('post_sale.validation.number_taken')]);
        }

        $note ??= new CommitmentNote;
        $before = $note->exists ? $this->linesOf($note) : [];
        $note->fill(['number' => $number, 'issued_at' => $data['issued_at']]);
        $note->amount = Money::fromCents($amount);
        $note->updated_by = $user->getKey();

        if (! $note->exists) {
            $note->forceFill(['tender_id' => $tender->getKey(), 'created_by' => $user->getKey()]);
        }

        $note->save();
        $this->syncLines($note, $lines);

        $after = $this->linesOf($note->unsetRelation('items'));

        if ($before !== $after) {
            $this->audit->log('commitment_notes.items_synced', $note, ['before' => $before, 'after' => $after]);
        }

        return [$note, array_values(array_unique($warnings))];
    }

    /**
     * @param  list<string>  $others  quantidades de OUTRAS notas para este item
     */
    private function checkQuantity(TenderItem $item, array $others, string $quantity, int $index): void
    {
        try {
            CommitmentArithmetic::remaining((string) $item->quantity, $others, $quantity);
        } catch (PostSaleException $e) {
            throw ValidationException::withMessages(["items.{$index}.quantity" => $e->reason === PostSaleException::EXCEEDS_AWARDED
                ? __('post_sale.validation.exceeds_awarded', [
                    'number' => $item->number,
                    'remaining' => Money::formatMilli((int) $e->remainingMilli),
                    'awarded' => TenderItem::formatQuantity((string) $item->quantity),
                    'used' => Money::formatMilli((int) (Money::quantityToMilli((string) $item->quantity) - $e->remainingMilli)),
                ])
                : __('post_sale.validation.quantity_invalid')]);
        }
    }

    private function checkValue(string $price, string $quantity, int $index): int
    {
        try {
            return AwardedTotal::cents($price, $quantity);
        } catch (PostSaleException $e) {
            throw ValidationException::withMessages(["items.{$index}.unit_price" => match ($e->reason) {
                PostSaleException::OUT_OF_RANGE => __('post_sale.validation.out_of_range'),
                PostSaleException::ZERO_VALUE => __('post_sale.validation.zero_value'),
                default => __('post_sale.validation.price_invalid'),
            }]);
        }
    }

    /**
     * @param  list<array{item: TenderItem, quantity: string, unit_price: string, cents: int}>  $lines
     */
    private function syncLines(CommitmentNote $note, array $lines): void
    {
        $existing = $note->items()->get()->keyBy('tender_item_id');
        $keep = [];

        foreach ($lines as $line) {
            $row = $existing->get($line['item']->getKey()) ?? new CommitmentNoteItem;
            $row->forceFill([
                'commitment_note_id' => $note->getKey(),
                'tender_item_id' => $line['item']->getKey(),
                'quantity' => $line['quantity'],
                'unit_price' => $line['unit_price'],
            ])->save();
            $keep[] = $row->getKey();
        }

        // M5b (2.9): linha com compra não sai do empenho (a FK restrict é a rede de segurança).
        $removed = $note->items()->whereNotIn('id', $keep)->with('tenderItem:id,number')->get();

        foreach ($removed as $row) {
            if ($row->purchase()->exists()) {
                throw ValidationException::withMessages(['items' => __('post_sale.validation.item_has_purchase_removed', ['number' => $row->tenderItem->number])]);
            }
        }

        $note->items()->whereNotIn('id', $keep)->delete();
    }

    /**
     * Linhas para a auditoria: nº do item, quantidade e preço.
     *
     * @return list<array{item: int, quantity: string, unit_price: string}>
     */
    private function linesOf(CommitmentNote $note): array
    {
        return $note->items()->with('tenderItem:id,number')->get()
            ->map(fn (CommitmentNoteItem $i) => ['item' => $i->tenderItem->number, 'quantity' => (string) $i->quantity, 'unit_price' => (string) $i->unit_price])
            ->sortBy('item')->values()->all();
    }
}
