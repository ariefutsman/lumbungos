<?php

declare(strict_types=1);

namespace App\Domain\Purchasing\Actions;

use App\Domain\Purchasing\Models\Supplier;

/**
 * Hapus supplier (soft delete). Pemeriksaan pemakaian di faktur ditambahkan di fase pembelian.
 */
final class DeleteSupplierAction
{
    public function execute(Supplier $supplier): void
    {
        $supplier->delete();
    }
}
