<?php

declare(strict_types=1);

namespace App\Domain\Purchasing\Actions;

use App\Domain\Purchasing\Models\Supplier;
use App\Domain\Shared\Exceptions\MasterDataException;
use App\Domain\Shared\Services\MasterUsageService;

/**
 * Hapus supplier (soft delete) bila belum dipakai transaksi (D-086).
 */
final class DeleteSupplierAction
{
    public function __construct(private readonly MasterUsageService $usage) {}

    public function execute(Supplier $supplier): void
    {
        if ($this->usage->isUsed($supplier)) {
            throw MasterDataException::make('supplier_in_use');
        }

        $supplier->delete();
    }
}
