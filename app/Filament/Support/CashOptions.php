<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Domain\Accounting\Models\Account;
use App\Domain\CashBank\Models\CashBankAccount;
use App\Domain\CashBank\Services\CashAccounts;
use App\Domain\CashBank\Services\CashBalanceService;
use App\Domain\Period\Services\PeriodService;
use App\Domain\Sales\Models\Customer;
use App\Support\Formatting\Rupiah;

/**
 * Pilihan form kas & bank: akun baris yang diizinkan (D-082), pelanggan, saldo rekening.
 */
final class CashOptions
{
    /**
     * @return array<int, string>
     */
    public static function lineAccounts(): array
    {
        return Account::query()
            ->postable()
            ->where('is_cash_bank', false)
            ->whereNotIn('id', app(CashAccounts::class)->controlledAccountIds())
            ->orderByRaw('code COLLATE "C"')
            ->get(['id', 'code', 'name'])
            ->mapWithKeys(fn (Account $account): array => [$account->id => $account->label()])
            ->all();
    }

    /**
     * @return array<int, string>
     */
    public static function customers(bool $activeOnly = true): array
    {
        return Customer::query()
            ->when($activeOnly, fn ($query) => $query->where('is_active', true))
            ->orderBy('code')
            ->get(['id', 'code', 'name'])
            ->mapWithKeys(fn (Customer $customer): array => [$customer->id => $customer->label()])
            ->all();
    }

    /**
     * Teks bantuan saldo rekening di cabang yang dipilih, per hari ini.
     */
    public static function balanceHint(mixed $cashBankAccountId, mixed $branchId): ?string
    {
        if (blank($cashBankAccountId)) {
            return null;
        }

        $accountId = CashBankAccount::query()->whereKey((int) $cashBankAccountId)->value('account_id');

        if ($accountId === null) {
            return null;
        }

        $balance = app(CashBalanceService::class)->balanceOf(
            (int) $accountId,
            blank($branchId) ? null : (int) $branchId,
            app(PeriodService::class)->today(),
        );

        return __('cash.fields.balance_now', ['amount' => Rupiah::display($balance)]);
    }
}
