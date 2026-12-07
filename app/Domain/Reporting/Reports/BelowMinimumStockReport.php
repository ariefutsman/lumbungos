<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Reports;

use App\Domain\Reporting\DTOs\ReportColumn;
use App\Domain\Reporting\DTOs\ReportDocument;
use App\Domain\Reporting\DTOs\ReportRow;
use App\Domain\Reporting\DTOs\ReportSection;
use App\Domain\Reporting\Services\InventoryReportService;
use App\Domain\Reporting\Support\ReportFilters;
use App\Domain\Tenancy\Enums\Permission;
use App\Domain\Tenancy\Models\Warehouse;
use App\Models\User;

/**
 * Stok di bawah minimum (PRD 12.2): total qty saat ini di gudang yang boleh diakses < stok minimum produk.
 */
final class BelowMinimumStockReport extends AbstractReport
{
    public function __construct(private readonly InventoryReportService $inventory) {}

    public static function key(): string
    {
        return 'stok-minimum';
    }

    public function title(): string
    {
        return __('reports.titles.below_minimum');
    }

    public function authorize(User $user): bool
    {
        return $user->can(Permission::InventoryView->value);
    }

    public function document(ReportFilters $filters, User $user): ReportDocument
    {
        $warehouseId = $filters->int('warehouse_id');
        $rows = [];

        foreach ($this->inventory->belowMinimum($this->inventory->warehouseIds($user, $warehouseId)) as $item) {
            $unit = $item['product']->baseUnit?->code;
            $rows[] = new ReportRow([$item['product']->label(), (string) $item['quantity'], (string) $item['minimum'], (string) $item['shortage'], $unit]);
        }

        return new ReportDocument(
            title: $this->title(),
            subtitle: [__('reports.inventory.current_position'), $warehouseId !== null ? (string) Warehouse::query()->whereKey($warehouseId)->value('name') : __('reports.all_warehouses')],
            sections: [new ReportSection(null, [
                ReportColumn::text(__('inventory.fields.product')),
                ReportColumn::quantity(__('reports.columns.stock')),
                ReportColumn::quantity(__('reports.columns.minimum')),
                ReportColumn::quantity(__('reports.columns.shortage')),
                ReportColumn::text(__('reports.columns.unit')),
            ], $rows, emptyText: __('reports.inventory.none_below_minimum'))],
        );
    }
}
