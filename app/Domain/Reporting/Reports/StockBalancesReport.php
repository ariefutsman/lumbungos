<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Reports;

use App\Domain\Inventory\Models\StockBalance;
use App\Domain\Reporting\DTOs\ReportColumn;
use App\Domain\Reporting\DTOs\ReportDocument;
use App\Domain\Reporting\DTOs\ReportRow;
use App\Domain\Reporting\DTOs\ReportSection;
use App\Domain\Reporting\Services\InventoryReportService;
use App\Domain\Reporting\Support\ReportFilters;
use App\Domain\Tenancy\Enums\Permission;
use App\Models\User;
use App\Support\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Ekspor Saldo Stok saat ini per produk-gudang (PRD 7.6), mengikuti filter gudang & "di bawah minimum".
 */
final class StockBalancesReport extends AbstractReport
{
    public function __construct(private readonly InventoryReportService $inventory) {}

    public static function key(): string
    {
        return 'saldo-stok';
    }

    public function title(): string
    {
        return __('inventory.balances.title');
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
        $balances = StockBalance::query()
            ->with(['product.baseUnit', 'warehouse'])
            ->join('products', 'products.id', '=', 'stock_balances.product_id')
            ->select('stock_balances.*')
            ->whereIn('stock_balances.warehouse_id', $this->inventory->warehouseIds($user, $filters->int('warehouse_id')))
            ->where(fn ($query) => $query->where('stock_balances.qty', '!=', 0)->orWhere('stock_balances.value', '!=', 0))
            ->when($filters->bool('below_minimum'), fn ($query) => $query->whereColumn('stock_balances.qty', '<', 'products.min_stock'))
            ->orderBy('products.sku')
            ->orderBy('stock_balances.warehouse_id')
            ->get();

        $rows = [];
        $total = Money::zero();

        foreach ($balances as $balance) {
            $rows[] = new ReportRow([
                $balance->product?->sku,
                $balance->product?->name,
                $balance->warehouse?->name,
                (string) BigDecimal::of((string) $balance->qty),
                $balance->product?->baseUnit?->code,
                Money::of((string) BigDecimal::of((string) $balance->avg_cost)->toScale(2, RoundingMode::HalfUp)),
                $balance->value,
            ]);
            $total = $total->plus($balance->value);
        }

        if ($rows !== []) {
            $rows[] = ReportRow::total([__('accounting.reports.total'), null, null, null, null, null, $total]);
        }

        return new ReportDocument(
            title: $this->title(),
            subtitle: [__('reports.inventory.current_position')],
            sections: [new ReportSection(null, [
                ReportColumn::text(__('inventory.fields.sku')),
                ReportColumn::text(__('inventory.fields.product')),
                ReportColumn::text(__('inventory.fields.warehouse')),
                ReportColumn::quantity(__('inventory.fields.quantity')),
                ReportColumn::text(__('reports.columns.unit')),
                ReportColumn::money(__('inventory.fields.average_cost')),
                ReportColumn::money(__('inventory.fields.value')),
            ], $rows, emptyText: __('inventory.balances.empty'))],
        );
    }
}
