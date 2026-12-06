<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Services;

use App\Domain\Inventory\DTOs\StockState;
use App\Support\Money\Money;
use App\Support\Quantity\Decimal;
use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;

/**
 * Rumus rata-rata tertimbang bergerak (PRD 7.6, D-043), tanpa float.
 *
 * - Masuk: avg_baru = (nilai_lama + nilai_masuk) / (qty_lama + qty_masuk), skala 6 HALF_UP.
 *   Bila qty baru ≤ 0 (stok minus diizinkan), avg = biaya per unit barang masuk.
 * - Keluar: biaya = bulat(qty × avg, 2); bila stok keluar habis, biaya = seluruh sisa nilai (tanpa sisa sen). Avg tidak berubah.
 */
final class AverageCost
{
    public static function in(StockState $previous, BigDecimal $quantity, Money $total): StockState
    {
        $qty = $previous->qty->plus($quantity);
        $value = $previous->value->plus($total);

        $avg = $qty->isPositive()
            ? BigRational::of($value->getAmount())->dividedBy($qty)->toScale(Decimal::COST_SCALE, RoundingMode::HalfUp)
            : self::unitCost($quantity, $total);

        return new StockState(Decimal::qty($qty), $value, $avg->isNegative() ? Decimal::cost(0) : $avg);
    }

    /**
     * @return array{0: Money, 1: StockState} [biaya keluar, posisi baru]
     */
    public static function out(StockState $previous, BigDecimal $quantity): array
    {
        $qty = $previous->qty->minus($quantity);

        $cost = $qty->isZero() && ! $previous->value->isNegative()
            ? $previous->value
            : Money::of($quantity->multipliedBy($previous->avgCost)->toScale(Money::SCALE, RoundingMode::HalfUp));

        // Sisa stok positif tidak boleh bernilai negatif karena pembulatan.
        if ($qty->isPositive() && ! $previous->value->isNegative() && $cost->isGreaterThan($previous->value)) {
            $cost = $previous->value;
        }

        return [$cost, new StockState(Decimal::qty($qty), $previous->value->minus($cost), $previous->avgCost)];
    }

    /**
     * Keluar dengan nilai tetap (pembalik barang masuk saat void, D-090): avg dihitung ulang dari sisa nilai.
     */
    public static function outAt(StockState $previous, BigDecimal $quantity, Money $total): StockState
    {
        $qty = $previous->qty->minus($quantity);
        $value = $previous->value->minus($total);

        $avg = $qty->isPositive()
            ? BigRational::of($value->getAmount())->dividedBy($qty)->toScale(Decimal::COST_SCALE, RoundingMode::HalfUp)
            : $previous->avgCost;

        return new StockState(Decimal::qty($qty), $value, $avg->isNegative() ? Decimal::cost(0) : $avg);
    }

    public static function unitCost(BigDecimal $quantity, Money $total): BigDecimal
    {
        if (! $quantity->isPositive()) {
            return Decimal::cost(0);
        }

        return BigRational::of($total->getAmount())->dividedBy($quantity)->toScale(Decimal::COST_SCALE, RoundingMode::HalfUp);
    }
}
