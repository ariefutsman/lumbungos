<?php

declare(strict_types=1);

namespace App\Support\Money;

use Brick\Math\BigNumber;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Cast kolom DECIMAL(20,2) ke value object Money (tanpa float).
 *
 * @implements CastsAttributes<Money|null, Money|BigNumber|int|string|null>
 */
final class MoneyCast implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?Money
    {
        if ($value === null) {
            return null;
        }

        return Money::of((string) $value);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_float($value)) {
            throw new InvalidArgumentException("Nilai uang [{$key}] tidak boleh float.");
        }

        if (! $value instanceof Money && ! $value instanceof BigNumber && ! is_int($value) && ! is_string($value)) {
            throw new InvalidArgumentException("Nilai uang [{$key}] tidak valid.");
        }

        return Money::of($value)->toDecimalString();
    }
}
