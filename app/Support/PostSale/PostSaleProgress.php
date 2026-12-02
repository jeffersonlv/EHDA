<?php

namespace App\Support\PostSale;

use App\Enums\PostSaleStep;
use App\Enums\StepState;

/**
 * Estado dos passos Empenho → Compra → Margem (M5b, 2.8 sem a NF). Pura: recebe contagens, nunca valores de compra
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
     * @return array<string, StepState> chaves: PostSaleStep::Commitment, Purchase, Margin
     */
    public static function steps(int $wonItems, int $fullyCommittedItems, int $notes, int $lines, int $purchases, int $purchasesWithTax): array
    {
        $commitment = $notes === 0 ? StepState::Pending : ($wonItems > 0 && $fullyCommittedItems >= $wonItems ? StepState::Done : StepState::InProgress);
        $purchaseDone = $lines > 0 && $purchases >= $lines;
        $purchase = $purchases === 0 ? StepState::Pending : ($purchaseDone ? StepState::Done : StepState::InProgress);
        $margin = ! $purchaseDone ? StepState::Pending : ($purchasesWithTax >= $purchases ? StepState::Done : StepState::InProgress);

        return [
            PostSaleStep::Commitment->value => $commitment,
            PostSaleStep::Purchase->value => $purchase,
            PostSaleStep::Margin->value => $margin,
        ];
    }
}
