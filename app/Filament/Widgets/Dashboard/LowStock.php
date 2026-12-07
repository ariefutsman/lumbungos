<?php

declare(strict_types=1);

namespace App\Filament\Widgets\Dashboard;

use App\Domain\Reporting\Services\DashboardService;
use App\Domain\Tenancy\Enums\Permission;
use App\Filament\Pages\Reports\BelowMinimumStock;
use App\Filament\Resources\PurchaseInvoices\PurchaseInvoiceResource;
use App\Models\User;
use Filament\Widgets\Widget;

/**
 * Stok di bawah minimum, maks. 5 baris (DESIGN 6.4). Tautan "Buat pesanan pembelian" membuka form faktur
 * pembelian dengan produk terisi (belum ada modul pesanan pembelian, D-054).
 */
class LowStock extends Widget
{
    use ReadsDashboardFilters;

    protected static ?int $sort = 5;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.low-stock';

    public static function canView(): bool
    {
        return static::managerCan(Permission::InventoryView);
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $rows = app(DashboardService::class)->lowStock($this->dashboardUser(), $this->branchId());
        /** @var User $user */
        $user = auth()->user();
        $canPurchase = $user->can(Permission::PurchaseCreate->value);

        return [
            'rows' => $rows,
            'allUrl' => BelowMinimumStock::getUrl(),
            'purchaseUrl' => fn (int $productId): ?string => $canPurchase ? PurchaseInvoiceResource::getUrl('create', ['produk' => $productId]) : null,
            'firstPurchaseUrl' => $canPurchase && $rows !== [] ? PurchaseInvoiceResource::getUrl('create', ['produk' => $rows[0]['product_id']]) : null,
        ];
    }
}
