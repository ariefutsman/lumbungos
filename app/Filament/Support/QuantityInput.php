<?php

declare(strict_types=1);

namespace App\Filament\Support;

use Filament\Forms\Components\TextInput;

/**
 * Input qty/rasio DECIMAL(20,4) tanpa float: nilai dikirim sebagai string desimal (maks. 4 angka di belakang koma).
 */
final class QuantityInput
{
    public static function make(string $name): TextInput
    {
        return TextInput::make($name)
            ->inputMode('decimal')
            ->rule('regex:/^\d{1,16}(\.\d{1,4})?$/')
            ->formatStateUsing(fn (mixed $state): ?string => $state === null ? null : self::trim((string) $state))
            ->dehydrateStateUsing(fn (mixed $state): ?string => blank($state) ? null : trim((string) $state));
    }

    /**
     * "12.5000" → "12.5", "1.0000" → "1".
     */
    public static function trim(string $value): string
    {
        return str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : $value;
    }
}
