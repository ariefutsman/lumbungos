<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Reports;

use App\Domain\Inventory\Models\Product;
use App\Domain\Inventory\Models\StockBalance;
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
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Nilai persediaan per tanggal per produk-gudang (PRD 12.2), dari saldo berjalan ledger stok.
 */
final class InventoryValueReport extends AbstractReport
{
    public function __construct(private readonly InventoryReportService $inventory) {}

    public static function key(): string
    {
        return 'nilai-persediaan';
    }

    public function title(): string
    {
        return __('reports.titles.inventory_value');
    }

    public function authorize(User $user): bool
    {
        return $user->can(Permission::InventoryView->value);
    }

    public function estimateRows(ReportFilters $filters, User $user): int
    {
        return StockBalance::query()->whereIn('warehouse_id', $this->inventory->warehouseIds($user, $filters->int('warehouse_id')))->count();
    }

    public function document(ReportFilters $filters, User $user): ReportDocument
    {
        $asOf = $filters->date('as_of', $this->today());
        $warehouseIds = $this->inventory->warehouseIds($user, $filters->int('warehouse_id'));
        $positions = $this->inventory->positionsAt($asOf, $warehouseIds);
        $products = Product::query()->withTrashed()->with('baseUnit')->whereKey($positions->pluck('product_id')->unique()->all())->get()->keyBy('id');
        $warehouses = Warehouse::query()->whereKey($warehouseIds)->pluck('name', 'id');

        $rows = [];
        $total = Money::zero();

        foreach ($positions->sortBy(fn (object $row): string => ($products[$row->product_id]->sku ?? '').'|'.($warehouses[$row->warehouse_id] ?? '')) as $row) {
            $product = $products[$row->product_id] ?? null;
            $quantity = BigDecimal::of((string) $row->balance_qty);
            $value = Money::of((string) $row->balance_value);
            $average = $quantity->isZero() ? null : Money::of((string) $value->getAmount()->dividedBy($quantity, 2, RoundingMode::HalfUp));

            $rows[] = new ReportRow([$product?->label() ?? '#'.$row->product_id, $warehouses[$row->warehouse_id] ?? '', (string) $quantity, $product?->baseUnit?->code, $average, $value]);
            $total = $total->plus($value);
        }

        if ($rows !== []) {
            $rows[] = ReportRow::total([__('accounting.reports.total'), null, null, null, null, $total]);
        }

        return new ReportDocument(
            title: $this->title(),
            subtitle: [$this->asOfLabel($asOf), $filters->int('warehouse_id') !== null ? (string) ($warehouses[$filters->int('warehouse_id')] ?? '') : __('reports.all_warehouses')],
            sections: [new ReportSection(null, [
                ReportColumn::text(__('inventory.fields.product')),
                ReportColumn::text(__('inventory.fields.warehouse')),
                ReportColumn::quantity(__('inventory.fields.quantity')),
                ReportColumn::text(__('reports.columns.unit')),
                ReportColumn::money(__('inventory.fields.average_cost')),
                ReportColumn::money(__('inventory.fields.value')),
            ], $rows, emptyText: __('reports.inventory.empty'))],
        );
    }
}
