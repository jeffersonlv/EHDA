<?php

namespace App\Enums;

/**
 * Cor da coluna do Kanban (ADR-0030): só tons do tema, para valer também no modo escuro.
 */
enum KanbanTone: string
{
    case Neutral = 'neutral';
    case Brand = 'brand';
    case Warning = 'warning';
    case Success = 'success';
    case Danger = 'danger';

    public function label(): string
    {
        return __('kanban.tones.'.$this->value);
    }

    /**
     * Classes literais: o Tailwind precisa enxergá-las.
     */
    public function borderClass(): string
    {
        return match ($this) {
            self::Neutral => 'border-t-line-strong',
            self::Brand => 'border-t-brand-400',
            self::Warning => 'border-t-warning-strong',
            self::Success => 'border-t-success-fg',
            self::Danger => 'border-t-danger-strong',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return array_combine(array_column(self::cases(), 'value'), array_map(fn (self $t) => $t->label(), self::cases()));
    }
}
