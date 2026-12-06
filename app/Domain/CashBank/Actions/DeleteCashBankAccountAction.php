<?php

declare(strict_types=1);

namespace App\Domain\CashBank\Actions;

use App\Domain\CashBank\Models\CashBankAccount;
use App\Domain\Shared\Exceptions\MasterDataException;
use App\Domain\Shared\Services\MasterUsageService;

/**
 * Menghapus detail rekening saja; akun COA beserta saldonya tetap ada (D-041). Rekening yang sudah dipakai transaksi tidak bisa dihapus (D-086).
 */
final class DeleteCashBankAccountAction
{
    public function __construct(private readonly MasterUsageService $usage) {}

    public function execute(CashBankAccount $cashBank): void
    {
        if ($this->usage->isUsed($cashBank)) {
            throw MasterDataException::make('cash_bank_in_use');
        }

        $cashBank->delete();
    }
}
