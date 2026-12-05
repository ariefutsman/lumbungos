<?php

declare(strict_types=1);

namespace App\Domain\Period\Enums;

enum PeriodStatus: string
{
    case Open = 'open';
    case Closed = 'closed';

    public function label(): string
    {
        return __('accounting.period_status.'.$this->value);
    }

    public function color(): string
    {
        return match ($this) {
            self::Open => 'success',
            self::Closed => 'gray',
        };
    }
}
