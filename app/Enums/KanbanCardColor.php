<?php

namespace App\Enums;

/**
 * Cor de identificação do cartão do Kanban. Não é prioridade: são campos independentes.
 */
enum KanbanCardColor: string
{
    case Red = 'red';
    case Orange = 'orange';
    case Yellow = 'yellow';
    case Green = 'green';
    case Blue = 'blue';
    case Purple = 'purple';
    case Pink = 'pink';
    case Gray = 'gray';

    public function label(): string
    {
        return __('kanban.colors.'.$this->value);
    }

    /**
     * Classes literais: o Tailwind precisa enxergá-las.
     */
    public function bgClass(): string
    {
        return match ($this) {
            self::Red => 'bg-red-500',
            self::Orange => 'bg-orange-500',
            self::Yellow => 'bg-yellow-400',
            self::Green => 'bg-green-600',
            self::Blue => 'bg-blue-600',
            self::Purple => 'bg-purple-600',
            self::Pink => 'bg-pink-500',
            self::Gray => 'bg-gray-400',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return array_combine(array_column(self::cases(), 'value'), array_map(fn (self $c) => $c->label(), self::cases()));
    }
}
