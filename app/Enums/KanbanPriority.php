<?php

namespace App\Enums;

/**
 * Prioridade do cartão do Kanban (ADR-0030).
 */
enum KanbanPriority: string
{
    case None = 'none';
    case Low = 'low';
    case Medium = 'medium';
    case High = 'high';
    case Urgent = 'urgent';

    public function label(): string
    {
        return __('kanban.priorities.'.$this->value);
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::None, self::Low => 'badge-neutral',
            self::Medium => 'badge-brand',
            self::High => 'badge-warning',
            self::Urgent => 'badge-danger',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return array_combine(array_column(self::cases(), 'value'), array_map(fn (self $p) => $p->label(), self::cases()));
    }
}
