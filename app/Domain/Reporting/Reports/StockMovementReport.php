<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Reports;

use App\Domain\Inventory\Models\Product;
use App\Domain\Reporting\DTOs\ReportColumn;
use App\Domain\Reporting\DTOs\ReportDocument;
use App\Domain\Reporting\DTOs\ReportRow;
use App\Domain\Reporting\DTOs\ReportSection;
use App\Domain\Reporting\Services\InventoryReportService;
use App\Domain\Reporting\Support\ReportFilters;
use App\Domain\Tenancy\Enums\Permission;
use App\Domain\Tenancy\Models\Warehouse;
use App\Models\User;
use App\Support\Money\Money;

/**
 * Pergerakan stok per produk (PRD 12.2): saldo awal, masuk, keluar, saldo akhir dalam rentang tanggal.
 */
final class StockMovementReport extends AbstractReport
{
    public function __construct(private readonly InventoryReportService $inventory) {}

    public static function key(): string
    {
        return 'pergerakan-stok';
    }

    public function title(): string
    {
        return __('reports.titles.stock_movement');
    }

    public function authorize(User $user): bool
    {
        return $user->can(Permission::InventoryView->value);
    }

    public function document(ReportFilters $filters, User $user): ReportDocument
    {
        [$from, $until] = $this->range($filters);
        $warehouseId = $filters->int('warehouse_id');
        $movements = $this->inventory->movements($from, $until, $this->inventory->warehouseIds($user, $warehouseId));
        $products = Product::query()->withTrashed()->with('baseUnit')->whereKey(array_keys($movements))->orderBy('sku')->get();

        $rows = [];
        $total = Money::zero();

        foreach ($products as $product) {
            $item = $movements[$product->id];
            $rows[] = new ReportRow([
                $product->label(),
                $product->baseUnit?->code,
                (string) $item['opening_qty'],
                (string) $item['in_qty'],
                (string) $item['out_qty'],
                (string) $item['closing_qty'],
                Money::of((string) $item['closing_value']),
            ]);
            $total = $total->plus((string) $item['closing_value']);
        }

        if ($rows !== []) {
            $rows[] = ReportRow::total([__('accounting.reports.total'), null, null, null, null, null, $total]);
        }

        return new ReportDocument(
            title: $this->title(),
            subtitle: [$this->periodLabel($from, $until), $warehouseId !== null ? (string) Warehouse::query()->whereKey($warehouseId)->value('name') : __('reports.all_warehouses')],
            sections: [new ReportSection(null, [
                ReportColumn::text(__('inventory.fields.product')),
                ReportColumn::text(__('reports.columns.unit')),
                ReportColumn::quantity(__('reports.columns.opening_qty')),
                ReportColumn::quantity(__('reports.columns.in')),
                ReportColumn::quantity(__('reports.columns.out')),
                ReportColumn::quantity(__('reports.columns.closing_qty')),
                ReportColumn::money(__('reports.columns.closing_value')),
            ], $rows, emptyText: __('reports.inventory.empty'))],
        );
    }
}
