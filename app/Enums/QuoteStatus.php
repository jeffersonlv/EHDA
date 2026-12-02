<?php

namespace App\Enums;

/**
 * Status do orçamento (ADR-0008): só awaiting → answered, e só o QuoteAnswerService grava.
 */
enum QuoteStatus: string
{
    case Awaiting = 'awaiting';
    case Answered = 'answered';

    public function label(): string
    {
        return __('quotes.status.'.$this->value);
    }

    /**
     * Token de status (nunca brand — D10 do M0).
     */
    public function tone(): string
    {
        return match ($this) {
            self::Awaiting => 'warning',
            self::Answered => 'success',
        };
    }

    public function badgeClass(): string
    {
        return 'badge-'.$this->tone();
    }
}
