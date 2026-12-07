<?php

declare(strict_types=1);

namespace App\Filament\Resources\PurchaseInvoices\Pages;

use App\Domain\Inventory\Enums\ProductType;
use App\Domain\Inventory\Models\Product;
use App\Domain\Inventory\Models\StockBalance;
use App\Domain\Purchasing\Actions\SavePurchaseInvoiceAction;
use App\Filament\Concerns\HandlesDomainExceptions;
use App\Filament\Resources\PurchaseInvoices\PurchaseInvoiceResource;
use App\Filament\Support\InventoryOptions;
use App\Filament\Support\PurchaseOptions;
use App\Filament\Support\QuantityInput;
use App\Models\User;
use Brick\Math\BigDecimal;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Livewire\Attributes\Url;

class CreatePurchaseInvoice extends CreateRecord
{
    use HandlesDomainExceptions;

    protected static string $resource = PurchaseInvoiceResource::class;

    protected static bool $canCreateAnother = false;

    /** Produk awal dari tautan "Buat pesanan pembelian" di dasbor (D-054: belum ada modul pesanan pembelian). */
    #[Url(as: 'produk')]
    public ?string $prefillProduct = null;

    protected function afterFill(): void
    {
        $product = is_numeric($this->prefillProduct)
            ? Product::query()->active()->where('type', ProductType::Stock->value)->find((int) $this->prefillProduct)
            : null;

        if ($product === null) {
            return;
        }

        $quantity = BigDecimal::of((string) $product->min_stock)->minus((string) StockBalance::query()->where('product_id', $product->id)->sum('qty'));
        $unitId = InventoryOptions::baseUnit($product->id);

        $this->data['lines'] = [(string) Str::uuid() => [
            'product_id' => $product->id,
            'unit_id' => $unitId,
            'quantity' => $quantity->isPositive() ? QuantityInput::trim((string) $quantity) : '1',
            'unit_price' => PurchaseOptions::unitPrice($product->id, $unitId),
        ]];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        /** @var User $user */
        $user = auth()->user();

        return $this->runDomainAction(fn () => app(SavePurchaseInvoiceAction::class)->execute($user, $data));
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return __('sales.document.saved');
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}
