<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Actions;

use App\Domain\Inventory\Models\Product;
use App\Domain\Shared\Exceptions\MasterDataException;
use App\Domain\Shared\Services\MasterUsageService;

/**
 * Hapus produk (soft delete) bila belum dipakai transaksi atau mutasi stok (D-086).
 */
final class DeleteProductAction
{
    public function __construct(private readonly MasterUsageService $usage) {}

    public function execute(Product $product): void
    {
        if ($this->usage->isUsed($product)) {
            throw MasterDataException::make('product_in_use');
        }

        $product->delete();
    }
}
