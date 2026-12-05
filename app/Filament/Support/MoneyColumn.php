<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Support\Formatting\Rupiah;
use App\Support\Money\Money;
use Filament\Tables\Columns\TextColumn;

/**
 * Kolom nominal Rupiah: rata kanan, angka tabular (DESIGN 7).
 */
final class MoneyColumn
{
    public static function make(string $name): TextColumn
    {
        return TextColumn::make($name)
            ->formatStateUsing(fn (mixed $state): string => $state === null ? '' : Rupiah::display($state instanceof Money ? $state : Money::of((string) $state)))
            ->alignEnd()
            ->extraCellAttributes(['class' => 'lumbung-money']);
    }
}
