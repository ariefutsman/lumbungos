<?php

declare(strict_types=1);

namespace App\Domain\Purchasing\Services;

use App\Domain\Accounting\Enums\AccountMappingKey;
use App\Domain\Accounting\Enums\AccountType;
use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Services\AccountMappingService;
use App\Domain\Inventory\Enums\ProductType;
use App\Domain\Inventory\Models\Product;
use App\Domain\Inventory\Services\StockAccounts;
use App\Domain\Tax\Enums\TaxType;
use App\Domain\Tax\Models\TaxRate;

/**
 * Akun jurnal pembelian (PRD 6.3, 7.3): override produk/kategori, lalu akun default perusahaan.
 */
final class PurchaseAccounts
{
    public function __construct(
        private readonly AccountMappingService $mappings,
        private readonly StockAccounts $stockAccounts,
    ) {}

    public function payable(): int
    {
        return $this->mapping(AccountMappingKey::AccountsPayable);
    }

    /**
     * Akun yang didebit baris pembelian: persediaan (barang stok) atau beban (non-stok/jasa, D-071).
     */
    public function debit(Product $product): int
    {
        return $product->type === ProductType::Stock ? $this->stockAccounts->inventory($product) : $this->expense($product);
    }

    public function expense(Product $product): int
    {
        return $product->resolveAccountId('expense_account_id') ?? $this->mapping(AccountMappingKey::PurchaseExpense);
    }

    /**
     * Akun tarif dipakai hanya bila jenisnya cocok dengan sisi pembelian (D-064): PPN Masukan = aset.
     */
    public function vatIn(?TaxRate $rate): int
    {
        return $this->rateAccount($rate, [AccountType::Asset]) ?? $this->mapping(AccountMappingKey::VatIn);
    }

    /**
     * PPh yang dipotong perusahaan = Utang PPh (kewajiban), sesuai jenis tarif.
     */
    public function withholdingPayable(?TaxRate $rate): int
    {
        return $this->rateAccount($rate, [AccountType::Liability]) ?? $this->mapping(match ($rate?->type) {
            TaxType::Pph42 => AccountMappingKey::Pph42Payable,
            TaxType::Pph21 => AccountMappingKey::Pph21Payable,
            default => AccountMappingKey::Pph23Payable,
        });
    }

    public function supplierDeposit(): int
    {
        return $this->mapping(AccountMappingKey::SupplierDeposit);
    }

    public function inventoryAdjustment(): int
    {
        return $this->stockAccounts->adjustment();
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
