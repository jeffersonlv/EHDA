<?php

namespace App\Enums;

enum StepState: string
{
    case Pending = 'pending';
    case InProgress = 'in_progress';
    case Done = 'done';

    public function label(): string
    {
        return __('post_sale.stepper.state.'.$this->value);
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Pending => 'badge-neutral',
            self::InProgress => 'badge-warning',
            self::Done => 'badge-success',
        };
    }
}
