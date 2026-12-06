<?php

declare(strict_types=1);

namespace App\Domain\Sales\Actions;

use App\Domain\Sales\Models\Customer;
use App\Domain\Shared\Exceptions\MasterDataException;
use App\Domain\Shared\Services\MasterUsageService;

/**
 * Hapus pelanggan (soft delete) bila belum dipakai transaksi (D-086).
 */
final class DeleteCustomerAction
{
    public function __construct(private readonly MasterUsageService $usage) {}

    public function execute(Customer $customer): void
    {
        if ($this->usage->isUsed($customer)) {
            throw MasterDataException::make('customer_in_use');
        }

        $customer->delete();
    }
}
