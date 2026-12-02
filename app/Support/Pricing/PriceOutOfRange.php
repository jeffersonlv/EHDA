<?php

namespace App\Support\Pricing;

use RuntimeException;

/**
 * O valor final sugerido passa do limite de decimal(14,2).
 */
class PriceOutOfRange extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Final price out of range.');
    }
}
