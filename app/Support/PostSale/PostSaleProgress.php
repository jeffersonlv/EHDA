<?php

namespace App\Support\PostSale;

use App\Enums\PostSaleStep;
use App\Enums\StepState;

/**
 * Estado dos passos Empenho → Compra → Nota fiscal → Margem (M5b/A03a, 2.8). Pura: recebe contagens, nunca valores de compra
 * (exceto "quantas compras já têm tributo estimado", que só decide o passo da Margem, exibido a quem vê Margens).
 */
final class PostSaleProgress
{
    /**
     * @param  int  $wonItems  itens vencidos
     * @param  int  $fullyCommittedItems  itens vencidos totalmente empenhados
     * @param  int  $notes  empenhos
     * @param  int  $lines  itens de empenho
     * @param  int  $purchases  itens de empenho com compra
     * @param  int  $purchasesWithTax  compras com tributo estimado informado
     * @param  int  $notesWithInvoice  empenhos com nota fiscal
     * @param  int  $invoiceItems  itens de nota fiscal
     * @param  int  $invoiceItemsWithTax  itens de nota fiscal com tributo real informado
     * @return array<string, StepState> chaves: PostSaleStep::Commitment, Purchase, Invoice, Margin
     */
    public static function steps(int $wonItems, int $fullyCommittedItems, int $notes, int $lines, int $purchases, int $purchasesWithTax, int $notesWithInvoice = 0, int $invoiceItems = 0, int $invoiceItemsWithTax = 0): array
    {
        $commitment = $notes === 0 ? StepState::Pending : ($wonItems > 0 && $fullyCommittedItems >= $wonItems ? StepState::Done : StepState::InProgress);
        $purchaseDone = $lines > 0 && $purchases >= $lines;
        $purchase = $purchases === 0 ? StepState::Pending : ($purchaseDone ? StepState::Done : StepState::InProgress);
        $invoiceDone = $notes > 0 && $notesWithInvoice >= $notes && $invoiceItemsWithTax >= $invoiceItems;
        $invoice = $notesWithInvoice === 0 ? StepState::Pending : ($invoiceDone ? StepState::Done : StepState::InProgress);
        $margin = ! $purchaseDone ? StepState::Pending : ($invoiceDone && $purchasesWithTax >= $purchases ? StepState::Done : StepState::InProgress);

        return [
            PostSaleStep::Commitment->value => $commitment,
            PostSaleStep::Purchase->value => $purchase,
            PostSaleStep::Invoice->value => $invoice,
            PostSaleStep::Margin->value => $margin,
        ];
    }
}
