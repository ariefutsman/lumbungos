<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Support\Money\Money;
use Filament\Forms\Components\TextInput;

/**
 * Input nominal Rupiah tanpa float: nilai dikirim sebagai string desimal (maks. 2 angka di belakang koma).
 *
 * `TextInput::numeric()` Filament mengubah nilai menjadi float, sehingga tidak dipakai untuk uang.
 */
final class MoneyInput
{
    public static function make(string $name): TextInput
    {
        return TextInput::make($name)
            ->prefix('Rp')
            ->inputMode('decimal')
            ->rule('regex:/^\d{1,18}(\.\d{1,2})?$/')
            ->formatStateUsing(fn (mixed $state): ?string => $state instanceof Money ? $state->toDecimalString() : ($state === null ? null : (string) $state))
            ->dehydrateStateUsing(fn (mixed $state): ?string => blank($state) ? null : trim((string) $state));
    }
}
