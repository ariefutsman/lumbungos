<?php

declare(strict_types=1);

namespace App\Domain\Shared\Support;

use App\Domain\Accounting\Enums\AccountType;
use App\Domain\Accounting\Models\Account;
use App\Domain\Shared\Exceptions\MasterDataException;
use Illuminate\Support\Collection;

/**
 * Aturan pilihan akun di master data (akun override, akun piutang pelanggan, akun pajak).
 * Akun harus akun detail yang aktif dengan tipe yang sesuai.
 */
final class AccountChoice
{
    /**
     * @var array<string, list<AccountType>>
     */
    private const ALLOWED = [
        'sales_account_id' => [AccountType::Revenue, AccountType::OtherIncome],
        'inventory_account_id' => [AccountType::Asset],
        'cogs_account_id' => [AccountType::Cogs, AccountType::Expense],
        'expense_account_id' => [AccountType::Expense, AccountType::Cogs, AccountType::OtherExpense, AccountType::Asset],
        'receivable_account_id' => [AccountType::Asset],
        'tax_account_id' => [AccountType::Asset, AccountType::Liability, AccountType::Expense],
    ];

    /**
     * @return list<AccountType>
     */
    public static function allowedTypes(string $purpose): array
    {
        return self::ALLOWED[$purpose];
    }

    /**
     * Pilihan akun untuk form: [id => "kode · nama"].
     *
     * @return array<int, string>
     */
    public static function options(string $purpose): array
    {
        /** @var Collection<int, Account> $accounts */
        $accounts = Account::query()
            ->postable()
            ->whereIn('type', array_map(fn (AccountType $type): string => $type->value, self::allowedTypes($purpose)))
            ->orderByRaw('code COLLATE "C"')
            ->get();

        return $accounts->mapWithKeys(fn (Account $account): array => [$account->id => $account->label()])->all();
    }

    /**
     * Pastikan akun valid; kembalikan id atau null bila kosong.
     */
    public static function validated(string $purpose, mixed $accountId): ?int
    {
        if (blank($accountId)) {
            return null;
        }

        $account = Account::query()->postable()->find((int) $accountId);

        if ($account === null || ! in_array($account->type, self::allowedTypes($purpose), true)) {
            throw MasterDataException::make('account_invalid');
        }

        return $account->id;
    }
}
