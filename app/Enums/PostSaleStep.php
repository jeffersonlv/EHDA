<?php

namespace App\Enums;

/**
 * Passos do pós-venda. Nota de empenho → compra → nota fiscal → margem (a NF voltou no A03a).
 */
enum PostSaleStep: string
{
    case Commitment = 'commitment';
    case Purchase = 'purchase';
    case Invoice = 'invoice';
    case Margin = 'margin';
}
