<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Enums;

enum StockDirection: string
{
    case In = 'in';
    case Out = 'out';

    public function label(): string
    {
        return __('inventory.direction.'.$this->value);
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $case): array => [$case->value => $case->label()])->all();
    }
}
