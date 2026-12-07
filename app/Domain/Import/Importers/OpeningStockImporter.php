<?php

declare(strict_types=1);

namespace App\Domain\Import\Importers;

use App\Domain\Import\DTOs\ImportColumn;
use App\Domain\Import\DTOs\ImportRow;
use App\Domain\Import\Enums\ImportType;
use App\Domain\Import\Services\ImportContext;
use App\Domain\Import\Services\ImportValue;
use App\Domain\Inventory\Actions\PostStockAdjustmentAction;
use App\Domain\Inventory\Actions\SaveStockAdjustmentAction;
use App\Domain\Inventory\Enums\StockAdjustmentKind;
use App\Domain\Inventory\Models\Product;
use App\Domain\Tenancy\Enums\Permission;
use App\Models\User;

/**
 * Stok awal (PRD 6.4): baris dikelompokkan per gudang menjadi satu penyesuaian saldo awal yang langsung diposting. Atomik.
 */
final class OpeningStockImporter extends BaseImporter
{
    public function __construct(
        private readonly SaveStockAdjustmentAction $save,
        private readonly PostStockAdjustmentAction $post,
    ) {}

    public function type(): ImportType
    {
        return ImportType::OpeningStock;
    }

    public function columns(): array
    {
        return [
            ImportColumn::required('kode_gudang', 'GDG-PST', __('import.hint.warehouse_code')),
            ImportColumn::required('sku', 'BRG-001', __('import.hint.product_sku')),
            ImportColumn::optional('kode_satuan', '', __('import.hint.unit_optional')),
            ImportColumn::required('qty', '100', __('import.hint.quantity')),
            ImportColumn::required('biaya_per_unit', '68000', __('import.hint.unit_cost')),
            ImportColumn::optional('catatan', '', __('import.hint.text')),
        ];
    }

    public function authorize(User $user): bool
    {
        return $this->can($user, Permission::InventoryManage, Permission::JournalCreate, Permission::JournalPost);
    }

    public function process(User $actor, array $rows, array $options, ImportContext $context): void
    {
        $this->grouped(
            $rows,
            $context,
            function (ImportRow $row): array {
                $productId = $this->productId($row, 'sku');

                return [
                    'warehouse_id' => $this->warehouseId($row, 'kode_gudang'),
                    'product_id' => $productId,
                    'unit_id' => $row->filled('kode_satuan') ? $this->unitId($row, 'kode_satuan') : (int) Product::query()->whereKey($productId)->value('base_unit_id'),
                    'quantity' => ImportValue::quantity($row->get('qty'), 'qty'),
                    'unit_cost' => ImportValue::money($row->get('biaya_per_unit'), 'biaya_per_unit', required: true),
                    'notes' => $this->text($row, 'catatan'),
                ];
            },
            fn (ImportRow $row, array $line): string => (string) $line['warehouse_id'],
            function (array $lines) use ($actor, $options): void {
                $adjustment = $this->save->execute($actor, [
                    'kind' => StockAdjustmentKind::Opening->value,
                    'date' => $options['date'] ?? null,
                    'warehouse_id' => $lines[0]['warehouse_id'],
                    'notes' => __('import.opening_stock_notes'),
                    'lines' => array_map(fn (array $line): array => array_diff_key($line, ['warehouse_id' => true]), $lines),
                ]);

                $this->post->execute($actor, $adjustment);
            },
        );
    }
}
