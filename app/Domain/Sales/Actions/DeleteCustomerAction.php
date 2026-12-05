<?php

declare(strict_types=1);

namespace App\Domain\Sales\Actions;

use App\Domain\Sales\Models\Customer;

/**
 * Hapus pelanggan (soft delete). Pemeriksaan pemakaian di faktur ditambahkan di fase penjualan.
 */
final class DeleteCustomerAction
{
    public function execute(Customer $customer): void
    {
        $customer->delete();
    }
}
