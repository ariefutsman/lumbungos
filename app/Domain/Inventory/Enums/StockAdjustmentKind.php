<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Enums;

/**
 * Penyesuaian stok biasa (lawan: Selisih Persediaan) atau saldo awal stok (lawan: Saldo Awal Ekuitas, PRD 7.8).
 */
enum StockAdjustmentKind: string
{
    case Adjustment = 'adjustment';
    case Opening = 'opening';

    public function label(): string
    {
        return __('inventory.adjustment_kind.'.$this->value);
    }

    public function movementType(): StockMovementType
    {
        return $this === self::Opening ? StockMovementType::Opening : StockMovementType::Adjustment;
    }
}
