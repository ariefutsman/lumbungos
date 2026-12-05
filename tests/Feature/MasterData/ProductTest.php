<?php

declare(strict_types=1);

use App\Domain\Accounting\Actions\DeleteAccountAction;
use App\Domain\Accounting\Actions\SaveAccountAction;
use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Inventory\Actions\DeleteProductCategoryAction;
use App\Domain\Inventory\Actions\DeleteUnitAction;
use App\Domain\Inventory\Actions\SaveProductAction;
use App\Domain\Inventory\Actions\SaveProductCategoryAction;
use App\Domain\Inventory\Actions\SaveUnitAction;
use App\Domain\Inventory\Enums\ProductType;
use App\Domain\Inventory\Models\Product;
use App\Domain\Inventory\Models\Unit;
use App\Domain\Shared\Exceptions\MasterDataException;
use App\Domain\Tenancy\Services\CurrentCompany;

/*
 * PRD 7.1: produk, kategori (akun override), satuan & konversi satuan.
 */

beforeEach(function () {
    $this->company = $this->createCompany();
    $this->inCompany($this->company);
    $this->unit = fn (string $code): int => (int) Unit::query()->where('code', $code)->value('id');
});

function productData(array $overrides = []): array
{
    return [
        'sku' => 'brg-001',
        'name' => 'Beras Premium 5 kg',
        'type' => 'stock',
        'base_unit_id' => (test()->unit)('PCS'),
        'sale_price' => '75000',
        'last_purchase_price' => '68000.50',
        'is_vat_applicable' => true,
        'min_stock' => '10.5',
        'is_active' => true,
        'conversions' => [],
        ...$overrides,
    ];
}

it('membuat produk dengan konversi satuan dan satuan dasar berasio 1', function () {
    $product = app(SaveProductAction::class)->execute(productData([
        'conversions' => [['unit_id' => ($this->unit)('BOX'), 'ratio' => '12']],
    ]));

    expect($product->sku)->toBe('BRG-001')
        ->and($product->type)->toBe(ProductType::Stock)
        ->and($product->sale_price->toDecimalString())->toBe('75000.00')
        ->and($product->last_purchase_price->toDecimalString())->toBe('68000.50')
        ->and((string) $product->min_stock)->toBe('10.5000')
        ->and($product->units()->with('unit')->get()->mapWithKeys(fn ($row) => [$row->unit->code => (string) $row->ratio])->all())
        ->toBe(['PCS' => '1.0000', 'BOX' => '12.0000']);
});

it('menyinkronkan konversi saat produk diubah', function () {
    $product = app(SaveProductAction::class)->execute(productData([
        'conversions' => [['unit_id' => ($this->unit)('BOX'), 'ratio' => '12']],
    ]));

    app(SaveProductAction::class)->execute(productData([
        'base_unit_id' => ($this->unit)('KG'),
        'conversions' => [['unit_id' => ($this->unit)('PCS'), 'ratio' => '0.25']],
    ]), $product);

    expect($product->units()->with('unit')->get()->mapWithKeys(fn ($row) => [$row->unit->code => (string) $row->ratio])->all())
        ->toBe(['PCS' => '0.2500', 'KG' => '1.0000']);
});

it('menyimpan minimum stok 0 untuk produk non-stok dan jasa', function () {
    $product = app(SaveProductAction::class)->execute(productData(['type' => 'service', 'base_unit_id' => ($this->unit)('JAM')]));

    expect((string) $product->min_stock)->toBe('0.0000')
        ->and($product->type->tracksStock())->toBeFalse();
});

it('menolak data produk yang tidak valid', function (Closure $overrides, string $message) {
    expect(fn () => app(SaveProductAction::class)->execute(productData($overrides())))->toThrow(MasterDataException::class, $message);
})->with([
    'satuan ganda' => [fn () => ['conversions' => [['unit_id' => (test()->unit)('PCS'), 'ratio' => '2']]], 'Satuan yang sama tidak boleh dipakai dua kali'],
    'rasio 0' => [fn () => ['conversions' => [['unit_id' => (test()->unit)('BOX'), 'ratio' => '0']]], 'Isi satuan harus lebih dari 0.'],
    'harga negatif' => [fn () => ['sale_price' => '-5'], 'Angka tidak valid.'],
    'harga float' => [fn () => ['sale_price' => 1500.5], 'Angka tidak valid.'],
    'harga 3 desimal' => [fn () => ['sale_price' => '10.125'], 'Angka tidak valid.'],
    'akun penjualan bertipe aset' => [fn () => ['sales_account_id' => test()->accountId('1-1101')], 'Akun yang dipilih tidak valid.'],
    'akun header' => [fn () => ['inventory_account_id' => test()->accountId('1-1')], 'Akun yang dipilih tidak valid.'],
]);

it('menolak SKU ganda di perusahaan yang sama tetapi mengizinkannya di perusahaan lain', function () {
    app(SaveProductAction::class)->execute(productData());

    expect(fn () => app(SaveProductAction::class)->execute(productData(['sku' => ' BRG-001 '])))
        ->toThrow(MasterDataException::class, 'Kode BRG-001 sudah dipakai.');

    $other = $this->createCompany();
    $product = app(CurrentCompany::class)->run($other, fn () => app(SaveProductAction::class)->execute(productData([
        'base_unit_id' => Unit::query()->where('code', 'PCS')->value('id'),
    ])));

    expect($product->company_id)->toBe($other->id);
});

it('mengizinkan SKU dipakai lagi setelah produk dihapus', function () {
    app(SaveProductAction::class)->execute(productData())->delete();

    expect(app(SaveProductAction::class)->execute(productData())->exists)->toBeTrue();
});

it('memakai akun override produk lalu kategori', function () {
    $category = app(SaveProductCategoryAction::class)->execute([
        'name' => 'Sembako',
        'sales_account_id' => $this->accountId('4-1000'),
        'cogs_account_id' => $this->accountId('5-1000'),
    ]);

    $product = app(SaveProductAction::class)->execute(productData([
        'category_id' => $category->id,
        'cogs_account_id' => $this->accountId('5-2000'),
    ]));

    expect($product->resolveAccountId('sales_account_id'))->toBe($this->accountId('4-1000'))
        ->and($product->resolveAccountId('cogs_account_id'))->toBe($this->accountId('5-2000'))
        ->and($product->resolveAccountId('inventory_account_id'))->toBeNull();
});

it('menolak nama kategori ganda tanpa membedakan huruf besar/kecil', function () {
    app(SaveProductCategoryAction::class)->execute(['name' => 'Sembako']);

    expect(fn () => app(SaveProductCategoryAction::class)->execute(['name' => 'SEMBAKO']))
        ->toThrow(MasterDataException::class, 'Kategori SEMBAKO sudah ada.');
});

it('menolak menghapus kategori dan satuan yang masih dipakai produk', function () {
    $category = app(SaveProductCategoryAction::class)->execute(['name' => 'Sembako']);
    app(SaveProductAction::class)->execute(productData([
        'category_id' => $category->id,
        'conversions' => [['unit_id' => ($this->unit)('BOX'), 'ratio' => '12']],
    ]));

    expect(fn () => app(DeleteProductCategoryAction::class)->execute($category))->toThrow(MasterDataException::class)
        ->and(fn () => app(DeleteUnitAction::class)->execute(Unit::query()->where('code', 'BOX')->sole()))->toThrow(MasterDataException::class);

    app(DeleteUnitAction::class)->execute(Unit::query()->where('code', 'LTR')->sole());

    expect(Unit::query()->where('code', 'LTR')->exists())->toBeFalse();
});

it('menyimpan satuan dengan kode kapital yang unik', function () {
    $unit = app(SaveUnitAction::class)->execute(['code' => 'lsn', 'name' => 'Lusin']);

    expect($unit->code)->toBe('LSN')
        ->and(fn () => app(SaveUnitAction::class)->execute(['code' => 'LSN', 'name' => 'Lusin lagi']))->toThrow(MasterDataException::class);
});

it('melindungi akun yang dipakai master data dari penghapusan dan penonaktifan', function () {
    $account = app(SaveAccountAction::class)->execute(['parent_id' => $this->accountId('4'), 'code' => '4-1900', 'name' => 'Penjualan Grosir', 'type' => 'revenue']);
    app(SaveProductAction::class)->execute(productData(['sales_account_id' => $account->id]));

    expect(app(DeleteAccountAction::class)->blockingReason($account))->toBe('account_in_use')
        ->and(fn () => app(SaveAccountAction::class)->execute([...$account->only(['parent_id', 'code', 'name']), 'type' => 'revenue', 'is_active' => false], $account))
        ->toThrow(AccountingException::class, 'Akun ini dipakai di master data');

    expect(Product::query()->count())->toBe(1);
});
