<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Domain\CashBank\Models\CashBankAccount;
use App\Domain\Inventory\Models\Product;
use App\Domain\Inventory\Models\ProductUnit;
use App\Domain\Sales\Enums\SalesInvoiceKind;
use App\Domain\Sales\Models\Customer;
use App\Domain\Sales\Models\SalesInvoice;
use App\Domain\Tax\Enums\TaxType;
use App\Domain\Tax\Models\TaxRate;
use App\Domain\Tenancy\Models\Warehouse;
use App\Models\User;
use App\Support\Formatting\Rupiah;
use App\Support\Money\Money;
use Brick\Math\BigDecimal;

/**
 * Pilihan form penjualan: pelanggan, produk (stok & jasa), rekening kas/bank, tarif pajak, dan harga bawaan.
 */
final class SalesOptions
{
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
     * @return array<int, string>
     */
    public static function products(): array
    {
        return Product::query()
            ->active()
            ->orderBy('sku')
            ->get(['id', 'sku', 'name'])
            ->mapWithKeys(fn (Product $product): array => [$product->id => $product->label()])
            ->all();
    }

    /**
     * Rekening kas/bank aktif: dipakai bersama (tanpa cabang) atau milik cabang dokumen (D-057).
     *
     * @return array<int, string>
     */
    public static function cashAccounts(?int $branchId): array
    {
        /** @var User|null $user */
        $user = auth()->user();

        if ($user === null) {
            return [];
        }

        return CashBankAccount::query()
            ->accessibleBy($user)
            ->with('account')
            ->whereHas('account', fn ($query) => $query->where('is_active', true))
            ->where(fn ($query) => $query->whereNull('branch_id')->when($branchId !== null, fn ($inner) => $inner->orWhere('branch_id', $branchId)))
            ->get()
            ->sortBy(fn (CashBankAccount $account): string => (string) $account->account?->code)
            ->mapWithKeys(fn (CashBankAccount $account): array => [$account->id => $account->label()])
            ->all();
    }

    public static function warehouseBranch(mixed $warehouseId): ?int
    {
        return blank($warehouseId) ? null : Warehouse::query()->whereKey((int) $warehouseId)->value('branch_id');
    }

    /**
     * @param  list<TaxType>  $types
     * @return array<int, string>
     */
    public static function taxRates(array $types): array
    {
        return TaxRate::query()
            ->whereIn('type', array_map(fn (TaxType $type): string => $type->value, $types))
            ->where('is_active', true)
            ->orderBy('code')
            ->get()
            ->mapWithKeys(fn (TaxRate $rate): array => [$rate->id => $rate->label().' ('.$rate->effectiveRateLabel().')'])
            ->all();
    }

    /**
     * Harga bawaan = harga jual produk × rasio satuan.
     */
    public static function unitPrice(mixed $productId, mixed $unitId): ?string
    {
        if (blank($productId)) {
            return null;
        }

        $product = Product::query()->find((int) $productId);

        if ($product === null) {
            return null;
        }

        $ratio = blank($unitId) ? '1' : (string) (ProductUnit::query()->where('product_id', $product->id)->where('unit_id', (int) $unitId)->value('ratio') ?? '1');

        return Money::of(BigDecimal::of($product->sale_price->toDecimalString())->multipliedBy($ratio))->toDecimalString();
    }

    /**
     * Faktur posted (bukan saldo awal) yang masih punya qty untuk diretur.
     *
     * @return array<int, string>
     */
    public static function returnableInvoices(): array
    {
        /** @var User|null $user */
        $user = auth()->user();

        if ($user === null) {
            return [];
        }

        return SalesInvoice::query()
            ->accessibleBy($user)
            ->posted()
            ->where('kind', '!=', SalesInvoiceKind::Opening->value)
            ->whereHas('lines', fn ($query) => $query->whereColumn('base_quantity', '>', 'returned_quantity'))
            ->with('customer')
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->limit(500)
            ->get()
            ->mapWithKeys(fn (SalesInvoice $invoice): array => [$invoice->id => "{$invoice->number} · {$invoice->customer?->name}"])
            ->all();
    }

    /**
     * Faktur posted pelanggan yang masih punya sisa piutang.
     *
     * @return array<int, string>
     */
    public static function openInvoices(mixed $customerId): array
    {
        /** @var User|null $user */
        $user = auth()->user();

        if ($user === null || blank($customerId)) {
            return [];
        }

        return SalesInvoice::query()
            ->accessibleBy($user)
            ->posted()
            ->where('customer_id', (int) $customerId)
            ->where('amount_due', '>', 0)
            ->orderBy('due_date')
            ->orderBy('id')
            ->get()
            ->mapWithKeys(fn (SalesInvoice $invoice): array => [$invoice->id => "{$invoice->number} · ".__('sales.fields.amount_due').' '.Rupiah::display($invoice->amount_due)])
            ->all();
    }
}
