<?php

namespace App\Enums;

/**
 * Passos do pós-venda. A nota fiscal (invoice) existe só como passo desabilitado "em breve" no M5b.
 */
enum PostSaleStep: string
{
    case Commitment = 'commitment';
    case Purchase = 'purchase';
    case Invoice = 'invoice';
    case Margin = 'margin';
}
