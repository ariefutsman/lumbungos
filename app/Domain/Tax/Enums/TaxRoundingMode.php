<?php

declare(strict_types=1);

namespace App\Domain\Tax\Enums;

use Brick\Math\RoundingMode;

/**
 * Aturan pembulatan nilai pajak (PRD 9.3). Bawaan: HALF_UP.
 */
enum TaxRoundingMode: string
{
    case HalfUp = 'half_up';
    case Up = 'up';
    case Down = 'down';

    public function label(): string
    {
        return __('tax.rounding_mode.'.$this->value);
    }

    public function toBrick(): RoundingMode
    {
        return match ($this) {
            self::HalfUp => RoundingMode::HalfUp,
            self::Up => RoundingMode::Up,
            self::Down => RoundingMode::Down,
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $case): array => [$case->value => $case->label()])->all();
    }
}
