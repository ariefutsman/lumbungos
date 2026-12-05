<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Enums;

enum RecalculationStatus: string
{
    case Pending = 'pending';
    case Running = 'running';
    case Done = 'done';
    case Failed = 'failed';

    public function label(): string
    {
        return __('inventory.recalculation_status.'.$this->value);
    }
}
