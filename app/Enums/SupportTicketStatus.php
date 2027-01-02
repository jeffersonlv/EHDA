<?php

namespace App\Enums;

/**
 * Situação do chamado de suporte (ADR-0028). Quem muda é só o SupportTicketService.
 */
enum SupportTicketStatus: string
{
    /** O cliente escreveu por último: aguarda o suporte. */
    case Open = 'open';

    /** O suporte escreveu por último: aguarda o cliente. */
    case Answered = 'answered';

    case Closed = 'closed';

    public function label(): string
    {
        return __('support_tickets.status.'.$this->value);
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Open => 'badge-warning',
            self::Answered => 'badge-success',
            self::Closed => 'badge-neutral',
        };
    }
}
