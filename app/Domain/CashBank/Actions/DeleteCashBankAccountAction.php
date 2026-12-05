<?php

declare(strict_types=1);

namespace App\Domain\CashBank\Actions;

use App\Domain\CashBank\Models\CashBankAccount;

/**
 * Menghapus detail rekening saja; akun COA beserta saldonya tetap ada (D-041).
 */
final class DeleteCashBankAccountAction
{
    public function execute(CashBankAccount $cashBank): void
    {
        $cashBank->delete();
    }
}
