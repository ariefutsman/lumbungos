<?php

declare(strict_types=1);

namespace App\Domain\Import\Importers;

use App\Domain\Import\DTOs\ImportColumn;
use App\Domain\Import\DTOs\ImportRow;
use App\Domain\Import\Enums\ImportType;
use App\Domain\Import\Services\ImportContext;
use App\Domain\Import\Services\ImportValue;
use App\Domain\Inventory\Actions\SaveProductAction;
use App\Domain\Inventory\Enums\ProductType;
use App\Domain\Tenancy\Enums\Permission;
use App\Models\User;

/**
 * Produk. Per baris; SKU yang sudah ada = error (tidak menimpa). Satuan konversi diatur di form produk (D-092).
 */
final class ProductImporter extends BaseImporter
{
    public function __construct(private readonly SaveProductAction $save) {}

    public function type(): ImportType
    {
        return ImportType::Products;
    }

    public function columns(): array
    {
        return [
            ImportColumn::required('sku', 'BRG-001', __('import.hint.sku')),
            ImportColumn::required('nama', 'Beras Premium 5 kg', __('import.hint.name')),
            ImportColumn::required('tipe', 'stock', __('import.hint.product_type')),
            ImportColumn::required('kode_satuan', 'PCS', __('import.hint.unit_code')),
            ImportColumn::optional('kategori', '', __('import.hint.category')),
            ImportColumn::optional('harga_jual', '75000', __('import.hint.money')),
            ImportColumn::optional('harga_beli_terakhir', '68000', __('import.hint.money')),
            ImportColumn::optional('kena_ppn', 'ya', __('import.hint.bool_default', ['default' => __('import.bool.yes')])),
            ImportColumn::optional('stok_minimum', '10', __('import.hint.quantity_optional')),
            ImportColumn::optional('aktif', 'ya', __('import.hint.bool_default', ['default' => __('import.bool.yes')])),
            ImportColumn::optional('keterangan', '', __('import.hint.text')),
        ];
    }

    public function authorize(User $user): bool
    {
        return $this->can($user, Permission::MasterManage);
    }

    public function process(User $actor, array $rows, array $options, ImportContext $context): void
    {
        $this->eachRow($rows, $context, function (ImportRow $row): void {
            $this->save->execute([
                'sku' => $this->required($row, 'sku'),
                'name' => $this->required($row, 'nama'),
                'type' => $this->enum(ProductType::class, $row, 'tipe')->value,
                'base_unit_id' => $this->unitId($row, 'kode_satuan'),
                'category_id' => $this->categoryId($row, 'kategori'),
                'sale_price' => ImportValue::money($row->get('harga_jual'), 'harga_jual'),
                'last_purchase_price' => ImportValue::money($row->get('harga_beli_terakhir'), 'harga_beli_terakhir'),
                'is_vat_applicable' => ImportValue::bool($row->get('kena_ppn'), 'kena_ppn', true),
                'min_stock' => ImportValue::decimal($row->get('stok_minimum'), 'stok_minimum'),
                'is_active' => ImportValue::bool($row->get('aktif'), 'aktif', true),
                'description' => $this->text($row, 'keterangan'),
            ]);
        });
    }
}
