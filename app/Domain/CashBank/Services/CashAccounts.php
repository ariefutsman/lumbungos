<?php

declare(strict_types=1);

namespace App\Domain\CashBank\Services;

use App\Domain\Accounting\Enums\AccountMappingKey;
use App\Domain\Accounting\Enums\AccountType;
use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Services\AccountMappingService;
use App\Domain\Inventory\Models\Product;
use App\Domain\Inventory\Models\ProductCategory;
use App\Domain\Sales\Models\Customer;
use App\Domain\Tax\Enums\TaxType;
use App\Domain\Tax\Models\TaxRate;

/**
 * Akun jurnal kas & bank (PRD 6.3, 7.4) dan daftar akun yang tidak boleh dipakai di baris kas masuk/keluar (D-082).
 */
final class CashAccounts
{
    /**
     * Akun default yang dikelola modul lain: piutang/utang (faktur), persediaan (stok), uang muka (pengembalian uang muka),
     * dan laba tahun berjalan (tutup buku).
     */
    private const CONTROLLED = [
        AccountMappingKey::AccountsReceivable,
        AccountMappingKey::AccountsPayable,
        AccountMappingKey::Inventory,
        AccountMappingKey::CustomerDeposit,
        AccountMappingKey::SupplierDeposit,
        AccountMappingKey::CurrentYearEarnings,
    ];

    public function __construct(private readonly AccountMappingService $mappings) {}

    /**
     * Akun detail aktif yang boleh dipakai di baris kas masuk/keluar.
     */
    public function isLineAccountAllowed(Account $account): bool
    {
        return ! $account->is_header
            && $account->is_active
            && ! $account->is_cash_bank
            && ! in_array($account->id, $this->controlledAccountIds(), true);
    }

    /**
     * @return list<int>
     */
    public function controlledAccountIds(): array
    {
        $ids = array_map(fn (AccountMappingKey $key): ?int => $this->mappings->accountId($key), self::CONTROLLED);
        $ids = [
            ...$ids,
            ...Customer::query()->withTrashed()->whereNotNull('receivable_account_id')->distinct()->pluck('receivable_account_id')->all(),
            ...ProductCategory::query()->withTrashed()->whereNotNull('inventory_account_id')->distinct()->pluck('inventory_account_id')->all(),
            ...Product::query()->withTrashed()->whereNotNull('inventory_account_id')->distinct()->pluck('inventory_account_id')->all(),
        ];

        return array_values(array_unique(array_map('intval', array_filter($ids))));
    }

    public function vatIn(?TaxRate $rate): int
    {
        return $this->rateAccount($rate, [AccountType::Asset]) ?? $this->mapping(AccountMappingKey::VatIn);
    }

    /**
     * PPh yang dipotong perusahaan saat membayar = Utang PPh sesuai jenis tarif.
     */
    public function withholdingPayable(?TaxRate $rate): int
    {
        return $this->rateAccount($rate, [AccountType::Liability]) ?? $this->mapping(match ($rate?->type) {
            TaxType::Pph42 => AccountMappingKey::Pph42Payable,
            TaxType::Pph21 => AccountMappingKey::Pph21Payable,
            default => AccountMappingKey::Pph23Payable,
        });
    }

    public function bankCharges(): int
    {
        return $this->mapping(AccountMappingKey::BankCharges);
    }

    public function customerDeposit(): int
    {
        return $this->mapping(AccountMappingKey::CustomerDeposit);
    }

    public function supplierDeposit(): int
    {
        return $this->mapping(AccountMappingKey::SupplierDeposit);
    }

    /**
     * @param  list<AccountType>  $types
     */
    private function rateAccount(?TaxRate $rate, array $types): ?int
    {
        if ($rate?->account_id === null) {
            return null;
        }

        $type = Account::query()->whereKey($rate->account_id)->value('type');

        return in_array(AccountType::tryFrom((string) ($type instanceof AccountType ? $type->value : $type)), $types, true) ? $rate->account_id : null;
    }

    private function mapping(AccountMappingKey $key): int
    {
        return $this->mappings->accountId($key) ?? throw AccountingException::make('mapping_missing', ['key' => $key->value]);
    }
}
