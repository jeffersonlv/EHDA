<?php

namespace App\Enums;

/**
 * Resultado por item (ADR-0010). Só o M5 grava resultados diferentes de pending.
 */
enum TenderItemResult: string
{
    case Pending = 'pending';
    case Won = 'won';
    case Lost = 'lost';
    case Disqualified = 'disqualified';
    case Ineligible = 'ineligible';
    case Challenged = 'challenged';

    public function label(): string
    {
        return __('tenders.results.'.$this->value);
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Pending => 'badge-warning',
            self::Won => 'badge-success',
            default => 'badge-neutral',
        };
    }

    /**
     * Resultados informados (todos menos pending), na ordem do resumo "2 venceu · 1 perdeu".
     *
     * @return list<self>
     */
    public static function informed(): array
    {
        return array_values(array_filter(self::cases(), fn (self $r) => $r !== self::Pending));
    }
}
