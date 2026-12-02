<?php

namespace App\Support\PostSale;

use RuntimeException;

/**
 * Entrada ou resultado do cálculo do pós-venda fora das regras (M5a, 2.2).
 * $reason: invalid_input (formato ou casas demais), out_of_range (passa de decimal(14,2) ou estouro),
 * zero_value (valor abaixo de 1 centavo) ou exceeds_awarded (soma empenhada acima da quantidade vencida).
 */
class PostSaleException extends RuntimeException
{
    public const INVALID_INPUT = 'invalid_input';

    public const OUT_OF_RANGE = 'out_of_range';

    public const ZERO_VALUE = 'zero_value';

    public const EXCEEDS_AWARDED = 'exceeds_awarded';

    public function __construct(public readonly string $reason, public readonly ?int $remainingMilli = null)
    {
        parent::__construct($reason);
    }
}
