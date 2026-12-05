<?php

declare(strict_types=1);

namespace App\Filament\Support;

use Filament\Forms\Components\TextInput;

/**
 * Input biaya per satuan DECIMAL(20,6) tanpa float (string desimal, maks. 6 angka di belakang koma).
 */
final class CostInput
{
    public static function make(string $name): TextInput
    {
        return TextInput::make($name)
            ->inputMode('decimal')
            ->rule('regex:/^\d{1,14}(\.\d{1,6})?$/')
            ->formatStateUsing(fn (mixed $state): ?string => $state === null ? null : QuantityInput::trim((string) $state))
            ->dehydrateStateUsing(fn (mixed $state): ?string => blank($state) ? null : trim((string) $state));
    }
}
