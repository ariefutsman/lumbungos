<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use App\Support\Money\Money;
use BackedEnum;

/**
 * Data form edit hanya berisi nilai sederhana (Livewire tidak bisa menyimpan objek Money/enum di state).
 */
trait FillsFormWithPlainValues
{
    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        return array_map(fn (mixed $value): mixed => match (true) {
            $value instanceof Money => $value->toDecimalString(),
            $value instanceof BackedEnum => $value->value,
            default => $value,
        }, $data);
    }
}
