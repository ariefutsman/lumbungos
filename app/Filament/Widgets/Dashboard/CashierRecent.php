<?php

declare(strict_types=1);

namespace App\Filament\Widgets\Dashboard;

use App\Domain\Reporting\Services\DashboardService;
use App\Domain\Sales\Models\SalesInvoice;
use App\Filament\Resources\SalesInvoices\SalesInvoiceResource;
use App\Models\User;
use Filament\Widgets\Widget;

/**
 * Dasbor Kasir: tombol "+ Penjualan tunai" dan 10 transaksi terakhir buatannya.
 */
class CashierRecent extends Widget
{
    use ReadsDashboardFilters;

    protected static ?int $sort = 11;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.cashier-recent';

    public static function canView(): bool
    {
        return CashierStats::canView();
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        /** @var User $user */
        $user = auth()->user();

        return [
            'recent' => app(DashboardService::class)->cashier($user)['recent'],
            'newSaleUrl' => $user->can('create', SalesInvoice::class) ? SalesInvoiceResource::getUrl('create', ['jenis' => 'cash']) : null,
        ];
    }

    public function invoiceUrl(int $id): string
    {
        return SalesInvoiceResource::getUrl('view', ['record' => $id]);
    }
}
