<?php

declare(strict_types=1);

namespace App\Domain\Sales\Services;

use App\Domain\Accounting\Enums\AccountMappingKey;
use App\Domain\Accounting\Enums\AccountType;
use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Services\AccountMappingService;
use App\Domain\Inventory\Models\Product;
use App\Domain\Sales\Models\Customer;
use App\Domain\Tax\Models\TaxRate;

/**
 * Akun jurnal penjualan (PRD 6.3, D-064): override pelanggan/produk/kategori, lalu akun default perusahaan.
 */
final class SalesAccounts
{
    public function __construct(private readonly AccountMappingService $mappings) {}

    public function receivable(Customer $customer): int
    {
        return $customer->receivable_account_id ?? $this->mapping(AccountMappingKey::AccountsReceivable);
    }

    public function revenue(Product $product): int
    {
        return $product->resolveAccountId('sales_account_id') ?? $this->mapping(AccountMappingKey::SalesRevenue);
    }

    public function cogs(Product $product): int
    {
        return $product->resolveAccountId('cogs_account_id') ?? $this->mapping(AccountMappingKey::Cogs);
    }

    /**
     * Akun tarif dipakai hanya bila jenisnya cocok dengan sisi penjualan (D-064): PPN Keluaran = kewajiban.
     */
    public function vatOut(?TaxRate $rate): int
    {
        return $this->rateAccount($rate, [AccountType::Liability]) ?? $this->mapping(AccountMappingKey::VatOut);
    }

    /**
     * PPh yang dipotong pelanggan = Pajak Dibayar di Muka (aset).
     */
    public function prepaidWithholding(?TaxRate $rate): int
    {
        return $this->rateAccount($rate, [AccountType::Asset]) ?? $this->mapping(AccountMappingKey::PrepaidTaxPph23);
    }

    public function customerDeposit(): int
    {
        return $this->mapping(AccountMappingKey::CustomerDeposit);
    }

    public function salesReturn(): int
    {
        return $this->mapping(AccountMappingKey::SalesReturn);
    }

    public function openingEquity(): int
    {
        return $this->mapping(AccountMappingKey::OpeningBalanceEquity);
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
