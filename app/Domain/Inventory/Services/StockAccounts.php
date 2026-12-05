<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Services;

use App\Domain\Accounting\Enums\AccountMappingKey;
use App\Domain\Accounting\Services\AccountMappingService;
use App\Domain\Inventory\Models\Product;

/**
 * Akun jurnal persediaan: akun persediaan produk (override produk → kategori → default, D-035) dan akun lawan.
 */
final class StockAccounts
{
    public function __construct(private readonly AccountMappingService $mappings) {}

    public function inventory(Product $product): int
    {
        return $product->resolveAccountId('inventory_account_id')
            ?? (int) $this->mappings->accountId(AccountMappingKey::Inventory);
    }

    public function adjustment(): int
    {
        return (int) $this->mappings->accountId(AccountMappingKey::InventoryAdjustment);
    }

    public function openingEquity(): int
    {
        return (int) $this->mappings->accountId(AccountMappingKey::OpeningBalanceEquity);
    }
}
