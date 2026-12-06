<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Domain\Inventory\Models\Product;
use App\Domain\Inventory\Models\ProductUnit;
use App\Domain\Purchasing\Enums\PurchaseInvoiceKind;
use App\Domain\Purchasing\Models\PurchaseInvoice;
use App\Domain\Purchasing\Models\Supplier;
use App\Models\User;
use App\Support\Formatting\Rupiah;
use App\Support\Money\Money;
use Brick\Math\BigDecimal;

/**
 * Pilihan form pembelian: supplier, harga beli bawaan, faktur yang bisa diretur/dibayar.
 */
final class PurchaseOptions
{
    /**
     * @return array<int, string>
     */
    public static function suppliers(bool $activeOnly = true): array
    {
        return Supplier::query()
            ->when($activeOnly, fn ($query) => $query->where('is_active', true))
            ->orderBy('code')
            ->get(['id', 'code', 'name'])
            ->mapWithKeys(fn (Supplier $supplier): array => [$supplier->id => $supplier->label()])
            ->all();
    }

    public static function supplierIsPkp(mixed $supplierId): bool
    {
        return ! blank($supplierId) && (bool) Supplier::query()->whereKey((int) $supplierId)->value('is_pkp');
    }

    /**
     * Harga bawaan = harga beli terakhir × rasio satuan (D-074).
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

        return Money::of(BigDecimal::of($product->last_purchase_price->toDecimalString())->multipliedBy($ratio))->toDecimalString();
    }

    /**
     * Faktur pembelian posted (bukan saldo awal) yang masih punya barang untuk diretur.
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

        return PurchaseInvoice::query()
            ->accessibleBy($user)
            ->posted()
            ->where('kind', '!=', PurchaseInvoiceKind::Opening->value)
            ->whereHas('lines', fn ($query) => $query->whereColumn('base_quantity', '>', 'returned_quantity')
                ->whereHas('product', fn ($product) => $product->where('type', '!=', 'service')))
            ->with('supplier')
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->limit(500)
            ->get()
            ->mapWithKeys(fn (PurchaseInvoice $invoice): array => [$invoice->id => "{$invoice->number} · {$invoice->supplier?->name}"])
            ->all();
    }

    /**
     * Faktur pembelian posted supplier yang masih punya sisa utang.
     *
     * @return array<int, string>
     */
    public static function openInvoices(mixed $supplierId): array
    {
        /** @var User|null $user */
        $user = auth()->user();

        if ($user === null || blank($supplierId)) {
            return [];
        }

        return PurchaseInvoice::query()
            ->accessibleBy($user)
            ->posted()
            ->where('supplier_id', (int) $supplierId)
            ->where('amount_due', '>', 0)
            ->orderBy('due_date')
            ->orderBy('id')
            ->get()
            ->mapWithKeys(fn (PurchaseInvoice $invoice): array => [$invoice->id => "{$invoice->number} · ".__('purchasing.fields.amount_due').' '.Rupiah::display($invoice->amount_due)])
            ->all();
    }
}
