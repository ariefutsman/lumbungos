<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Reports;

use App\Domain\Inventory\Models\Product;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Inventory\Services\StockCardService;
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
 * Ekspor Kartu Stok satu produk di satu gudang (PRD 7.6).
 */
final class StockCardReport extends AbstractReport
{
    public function __construct(
        private readonly StockCardService $cards,
        private readonly InventoryReportService $inventory,
    ) {}

    public static function key(): string
    {
        return 'kartu-stok';
    }

    public function title(): string
    {
        return __('inventory.card.title');
    }

    public function authorize(User $user): bool
    {
        return $user->can(Permission::InventoryView->value);
    }

    public function estimateRows(ReportFilters $filters, User $user): int
    {
        [$from, $until] = $this->range($filters);

        return StockMovement::query()
            ->where('product_id', (int) $filters->int('product_id'))
            ->where('warehouse_id', (int) $filters->int('warehouse_id'))
            ->whereBetween('date', [$from->toDateString(), $until->toDateString()])
            ->count();
    }

    public function document(ReportFilters $filters, User $user): ReportDocument
    {
        [$from, $until] = $this->range($filters);
        $product = Product::query()->withTrashed()->with('baseUnit')->find($filters->int('product_id'));
        $warehouseId = $filters->int('warehouse_id');
        $allowed = $warehouseId !== null && in_array($warehouseId, $this->inventory->warehouseIds($user), true);
        $columns = [
            ReportColumn::text(__('inventory.fields.date')),
            ReportColumn::text(__('inventory.fields.number')),
            ReportColumn::text(__('inventory.fields.movement_type')),
            ReportColumn::quantity(__('inventory.fields.qty_in')),
            ReportColumn::quantity(__('inventory.fields.qty_out')),
            ReportColumn::money(__('inventory.fields.value')),
            ReportColumn::quantity(__('inventory.fields.balance_qty')),
            ReportColumn::money(__('inventory.fields.balance_value')),
        ];

        if ($product === null || ! $allowed) {
            return new ReportDocument($this->title(), [$this->periodLabel($from, $until)], [new ReportSection(null, $columns, [], emptyText: __('reports.inventory.choose_product'))]);
        }

        $page = 1;
        $card = $this->cards->card($product->id, $warehouseId, $from, $until, 1000, $page);
        $rows = [ReportRow::subtotal([__('accounting.reports.opening_balance'), null, null, null, null, null, (string) $card['opening']->qty, $card['opening']->value])];

        while (true) {
            /** @var StockMovement $movement */
            foreach ($card['rows']->items() as $movement) {
                $rows[] = new ReportRow([
                    $movement->date->format('d/m/Y'),
                    (string) ($movement->source?->getAttribute('number') ?? ''),
                    $movement->type->label(),
                    (string) $movement->qty_in,
                    (string) $movement->qty_out,
                    $movement->total_cost,
                    (string) $movement->balance_qty,
                    $movement->balance_value,
                ]);
            }

            if (! $card['rows']->hasMorePages()) {
                break;
            }

            $card = $this->cards->card($product->id, $warehouseId, $from, $until, 1000, ++$page);
        }

        $rows[] = ReportRow::total([__('accounting.reports.closing_balance'), null, null, null, null, null, (string) $card['closing']->qty, $card['closing']->value]);

        return new ReportDocument(
            title: $this->title(),
            subtitle: [$product->label().' ('.$product->baseUnit?->code.')', (string) Warehouse::query()->withTrashed()->whereKey($warehouseId)->value('name'), $this->periodLabel($from, $until)],
            sections: [new ReportSection(null, $columns, $rows)],
        );
    }
}
