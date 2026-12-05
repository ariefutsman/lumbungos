<?php

declare(strict_types=1);

use App\Domain\Inventory\Enums\StockDocumentStatus;
use App\Domain\Inventory\Models\StockAdjustment;
use App\Domain\Inventory\Models\StockOpname;
use App\Domain\Inventory\Models\StockTransfer;
use App\Domain\Inventory\Services\InventorySettingsService;
use App\Domain\Tenancy\Models\Warehouse;
use App\Filament\Pages\Inventory\InventorySettings;
use App\Filament\Pages\Inventory\StockBalances;
use App\Filament\Pages\Inventory\StockCard;
use App\Filament\Resources\OpeningStocks\Pages\CreateOpeningStock;
use App\Filament\Resources\StockAdjustments\Pages\CreateStockAdjustment;
use App\Filament\Resources\StockAdjustments\Pages\EditStockAdjustment;
use App\Filament\Resources\StockAdjustments\Pages\ViewStockAdjustment;
use App\Filament\Resources\StockOpnames\Pages\CreateStockOpname;
use App\Filament\Resources\StockOpnames\Pages\ViewStockOpname;
use App\Filament\Resources\StockTransfers\Pages\CreateStockTransfer;
use App\Filament\Resources\StockTransfers\Pages\ViewStockTransfer;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Repeater;
use Livewire\Livewire;

/*
 * Alur UI Filament Fase 4: semua aksi lewat action domain.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Jakarta'));
    $this->company = $this->createCompany();
    $this->owner = $this->ownerOf($this->company);
    $this->actingInCompany($this->owner, $this->company);
    $this->inCompany($this->company);
    $this->product = $this->stockProduct();
    $this->undoRepeaterFake = Repeater::fake();
});

afterEach(function () {
    ($this->undoRepeaterFake)();
});

function adjustmentForm(array $line, string $date = '2026-12-05'): array
{
    return [
        'date' => $date,
        'warehouse_id' => test()->warehouseId(),
        'notes' => 'Barang ditemukan',
        'lines' => [['product_id' => test()->product->id, 'unit_id' => test()->unitId('BOX'), 'notes' => null, ...$line]],
    ];
}

it('membuat, mengubah, lalu memposting penyesuaian stok lewat form', function () {
    Livewire::test(CreateStockAdjustment::class)
        ->fillForm(adjustmentForm(['direction' => 'in', 'quantity' => '2', 'unit_cost' => '50000']))
        ->call('create')
        ->assertHasNoFormErrors();

    $draft = StockAdjustment::query()->sole();
    expect($draft->status)->toBe(StockDocumentStatus::Draft)
        ->and($draft->lines()->first()->base_quantity)->toBe('20.0000');

    Livewire::test(EditStockAdjustment::class, ['record' => $draft->getRouteKey()])
        ->assertFormSet(['notes' => 'Barang ditemukan'])
        ->fillForm(adjustmentForm(['direction' => 'in', 'quantity' => '3', 'unit_cost' => '40000']))
        ->call('save')
        ->assertHasNoFormErrors();

    Livewire::test(ViewStockAdjustment::class, ['record' => $draft->getRouteKey()])
        ->callAction('post')
        ->assertNotified('Dokumen ADJ/PST/2026/12/00001 diposting.');

    expect($draft->fresh()->status)->toBe(StockDocumentStatus::Posted)
        ->and($this->stock($this->product))->toBe(['qty' => '30.0000', 'value' => '120000.00', 'avg' => '4000.000000']);
});

it('memberi tahu dan tetap draft bila stok tidak cukup saat posting', function () {
    Livewire::test(CreateStockAdjustment::class)
        ->fillForm(adjustmentForm(['direction' => 'out', 'quantity' => '1', 'unit_cost' => null]))
        ->call('create')
        ->assertHasNoFormErrors();

    $draft = StockAdjustment::query()->sole();

    Livewire::test(ViewStockAdjustment::class, ['record' => $draft->getRouteKey()])
        ->callAction('post')
        ->assertNotified('Stok BRG-01 · Barang BRG-01 tidak cukup pada 05/12/2026. Tersedia 0.');

    expect($draft->fresh()->status)->toBe(StockDocumentStatus::Draft);
});

it('mewajibkan biaya pada saldo awal stok', function () {
    Livewire::test(CreateOpeningStock::class)
        ->fillForm(adjustmentForm(['quantity' => '1', 'unit_cost' => null]))
        ->call('create')
        ->assertHasFormErrors(['lines.0.unit_cost']);

    Livewire::test(CreateOpeningStock::class)
        ->fillForm(adjustmentForm(['quantity' => '1', 'unit_cost' => '12000']))
        ->call('create')
        ->assertHasNoFormErrors();

    expect(StockAdjustment::query()->sole()->kind->value)->toBe('opening');
});

it('memindahkan stok lewat form transfer', function () {
    $this->stockIn($this->product, '2026-12-01', '10', '1000');
    $second = Warehouse::query()->create(['branch_id' => $this->branchId(), 'code' => 'UTAMA-2', 'name' => 'Gudang Belakang']);

    Livewire::test(CreateStockTransfer::class)
        ->fillForm([
            'date' => '2026-12-05',
            'warehouse_id' => $this->warehouseId(),
            'to_warehouse_id' => $this->warehouseId(),
            'lines' => [['product_id' => $this->product->id, 'unit_id' => $this->unitId('PCS'), 'quantity' => '4', 'notes' => null]],
        ])
        ->call('create')
        ->assertHasFormErrors(['to_warehouse_id']);

    Livewire::test(CreateStockTransfer::class)
        ->fillForm([
            'date' => '2026-12-05',
            'warehouse_id' => $this->warehouseId(),
            'to_warehouse_id' => $second->id,
            'lines' => [['product_id' => $this->product->id, 'unit_id' => $this->unitId('PCS'), 'quantity' => '4', 'notes' => null]],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    Livewire::test(ViewStockTransfer::class, ['record' => StockTransfer::query()->sole()->getRouteKey()])
        ->callAction('post')
        ->assertNotified();

    expect($this->stock($this->product, $second->id)['qty'])->toBe('4.0000');
});

it('mengisi stok sistem pada form opname lalu memposting', function () {
    $this->stockIn($this->product, '2026-12-01', '10', '1000');

    $component = Livewire::test(CreateStockOpname::class)
        ->fillForm(['date' => '2026-12-05', 'warehouse_id' => $this->warehouseId()])
        ->callAction(TestAction::make('fillSystem')->schemaComponent('linesSection', schema: 'form'));

    $lines = $component->get('data.lines');
    expect(collect($lines)->first()['system_quantity'])->toBe('10');

    $component
        ->fillForm(['lines' => [['product_id' => $this->product->id, 'system_quantity' => '10', 'physical_quantity' => '7', 'unit_cost' => null, 'notes' => 'Rusak']]])
        ->call('create')
        ->assertHasNoFormErrors();

    Livewire::test(ViewStockOpname::class, ['record' => StockOpname::query()->sole()->getRouteKey()])
        ->callAction('post')
        ->assertNotified('Dokumen OP/PST/2026/12/00001 diposting.');

    expect($this->stock($this->product)['qty'])->toBe('7.0000');
});

it('menampilkan saldo stok dan kartu stok', function () {
    $this->stockIn($this->product, '2026-12-01', '10', '1000');
    $this->stockOut($this->product, '2026-12-03', '4');

    Livewire::test(StockBalances::class)
        ->assertSee('BRG-01')
        ->assertSee('Rp 6.000');

    Livewire::test(StockCard::class, ['product' => (string) $this->product->id, 'warehouse' => (string) $this->warehouseId()])
        ->assertSee('ADJ/PST/2026/12/00001')
        ->assertSee('ADJ/PST/2026/12/00002')
        ->assertSee('Rp 6.000');
});

it('menyimpan pengaturan stok minus', function () {
    Livewire::test(InventorySettings::class)
        ->assertFormSet(['allow_negative_stock' => false])
        ->fillForm(['allow_negative_stock' => true])
        ->call('save')
        ->assertNotified('Pengaturan persediaan tersimpan.');

    expect(app(InventorySettingsService::class)->allowsNegativeStock())->toBeTrue();
});
