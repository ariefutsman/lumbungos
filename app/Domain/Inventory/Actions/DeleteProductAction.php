<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Actions;

use App\Domain\Inventory\Models\Product;

/**
 * Hapus produk (soft delete). Pemeriksaan pemakaian di transaksi ditambahkan saat modul transaksi dibuat.
 */
final class DeleteProductAction
{
    public function execute(Product $product): void
    {
        $product->delete();
    }
}
