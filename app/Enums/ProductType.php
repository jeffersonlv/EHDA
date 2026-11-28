<?php

namespace App\Enums;

/**
 * Tipo do item do catálogo (M1).
 */
enum ProductType: string
{
    case Product = 'product';
    case Service = 'service';

    public function label(): string
    {
        return __('products.types.'.$this->value);
    }
}
