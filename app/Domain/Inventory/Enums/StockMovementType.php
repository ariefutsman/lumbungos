<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Enums;

/**
 * Jenis mutasi di ledger stok (PRD 7.6). Penjualan & retur penjualan sejak Fase 5; pembelian di Fase 6.
 */
enum StockMovementType: string
{
    case Opening = 'opening';
    case Adjustment = 'adjustment';
    case Opname = 'opname';
    case TransferIn = 'transfer_in';
    case TransferOut = 'transfer_out';
    case Sale = 'sale';
    case SalesReturn = 'sales_return';
    case Purchase = 'purchase';
    case PurchaseReturn = 'purchase_return';
    /** Pembalik mutasi dokumen yang di-void (D-090). */
    case Void = 'void';

    public function label(): string
    {
        return __('inventory.movement_type.'.$this->value);
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $case): array => [$case->value => $case->label()])->all();
    }
}
