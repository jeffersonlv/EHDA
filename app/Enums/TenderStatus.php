<?php

namespace App\Enums;

/**
 * Status do edital (ADR-0004, ADR-0010), derivado dos itens pelo TenderStatusResolver.
 * "Impugnado" não é status: é o selo de um edital lost com todos os itens challenged (P3).
 */
enum TenderStatus: string
{
    case Scheduled = 'scheduled';
    case Pending = 'pending';
    case Won = 'won';
    case PartiallyWon = 'partially_won';
    case Lost = 'lost';

    public function label(): string
    {
        return __('tenders.status.'.$this->value);
    }

    /**
     * Token de status (nunca brand — D10 do M0).
     */
    public function tone(): string
    {
        return match ($this) {
            self::Scheduled => 'neutral',
            self::Pending => 'warning',
            self::Won, self::PartiallyWon => 'success',
            self::Lost => 'neutral',
        };
    }

    public function badgeClass(): string
    {
        return 'badge-'.$this->tone();
    }

    /**
     * Status que ainda esperam resultado (sem item informado depois da sessão).
     */
    public function awaitsResult(): bool
    {
        return $this === self::Scheduled || $this === self::Pending;
    }
}
