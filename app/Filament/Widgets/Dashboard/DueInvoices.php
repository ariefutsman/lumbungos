<?php

declare(strict_types=1);

namespace App\Filament\Widgets\Dashboard;

use App\Domain\Reporting\Services\DashboardService;
use App\Domain\Tenancy\Enums\Permission;
use App\Filament\Pages\Sales\ReceivableAging;
use App\Filament\Resources\SalesInvoices\SalesInvoiceResource;
use Filament\Widgets\Widget;

/**
 * Faktur jatuh tempo 7 hari ke depan, maks. 5 (DESIGN 6.3).
 */
class DueInvoices extends Widget
{
    use ReadsDashboardFilters;

    protected static ?int $sort = 3;

    protected string $view = 'filament.widgets.due-invoices';

    public static function canView(): bool
    {
        return static::managerCan(Permission::SalesView);
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'invoices' => app(DashboardService::class)->dueInvoices($this->dashboardUser(), $this->branchId()),
            'today' => app(DashboardService::class)->today(),
            'allUrl' => ReceivableAging::getUrl(),
        ];
    }

    public function invoiceUrl(int $id): string
    {
        return SalesInvoiceResource::getUrl('view', ['record' => $id]);
    }
}
