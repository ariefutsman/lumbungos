<?php

declare(strict_types=1);

use App\Domain\Accounting\Services\LedgerService;
use App\Domain\Inventory\Actions\FillStockOpnameLinesAction;
use App\Domain\Inventory\Actions\PostStockOpnameAction;
use App\Domain\Inventory\Actions\SaveStockOpnameAction;
use App\Domain\Inventory\Actions\UpdateInventorySettingsAction;
use App\Domain\Inventory\Actions\VoidStockDocumentAction;
use App\Domain\Inventory\Enums\StockDocumentStatus;
use App\Domain\Inventory\Exceptions\InventoryException;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Shared\Exceptions\VoidException;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Plan;
use App\Domain\Tenancy\Models\Warehouse;
use Carbon\CarbonImmutable;

/*
 * PRD 8 & D-090: void dokumen persediaan membalik mutasi stok (nilai sama) dan jurnalnya, lalu menghitung ulang biaya rata-rata.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Jakarta'));
    $this->company = $this->createCompany();
    $this->company->subscriptions()->update(['plan_id' => Plan::query()->where('code', 'bisnis')->value('id')]);
    $this->owner = $this->ownerOf($this->company);
    $this->actingAs($this->owner);
    $this->inCompany($this->company);
    $this->product = $this->stockProduct();
    $this->void = fn (object $document) => app(VoidStockDocumentAction::class)->execute($this->owner, $document, 'Salah gudang');
    $this->balances = fn (): array => collect(app(LedgerService::class)->trialBalance(CarbonImmutable::parse('2026-12-31'))->rows)
        ->mapWithKeys(fn ($row): array => [$row->account->code => $row->balance->toDecimalString()])
        ->all();
});

it('void penyesuaian masuk ditolak bila stoknya sudah terpakai, kecuali stok minus diizinkan', function () {
    $in = $this->stockIn($this->product, '2026-12-01', '10', '1000');
    $this->stockOut($this->product, '2026-12-05', '4');

    expect(fn () => ($this->void)($in))->toThrow(InventoryException::class, 'minus')
        ->and($in->fresh()->status)->toBe(StockDocumentStatus::Posted)
        ->and($this->stock($this->product)['qty'])->toBe('6.0000');

    app(UpdateInventorySettingsAction::class)->execute(['allow_negative_stock' => true]);
    ($this->void)($in);

    expect($in->fresh()->status)->toBe(StockDocumentStatus::Void)
        ->and($this->stock($this->product)['qty'])->toBe('-4.0000');
});

it('void penyesuaian keluar mengembalikan stok dan jurnal seperti semula', function () {
    $this->stockIn($this->product, '2026-12-01', '10', '1000');
    $before = ($this->balances)();
    $out = $this->stockOut($this->product, '2026-12-05', '3');

    ($this->void)($out);

    expect($this->stock($this->product))->toBe(['qty' => '10.0000', 'value' => '10000.00', 'avg' => '1000.000000'])
        ->and(($this->balances)())->toBe($before)
        ->and(fn () => ($this->void)($out))->toThrow(VoidException::class, 'sudah di-void');
});

it('void transfer antar cabang mengembalikan stok kedua gudang dan saldo persediaan per cabang', function () {
    $bandung = Branch::query()->create(['code' => 'BDG', 'name' => 'Bandung']);
    $remote = Warehouse::query()->create(['branch_id' => $bandung->id, 'code' => 'BDG-01', 'name' => 'Gudang Bandung'])->id;
    $this->stockIn($this->product, '2026-12-01', '10', '1000');
    $before = ($this->balances)();
    $transfer = $this->transfer($this->product, '2026-12-03', '4', $this->warehouseId(), $remote);

    expect($this->stock($this->product, $remote)['qty'])->toBe('4.0000');

    ($this->void)($transfer);

    expect($this->stock($this->product)['qty'])->toBe('10.0000')
        ->and($this->stock($this->product, $remote)['qty'])->toBe('0.0000')
        ->and($this->stock($this->product, $remote)['value'])->toBe('0.00')
        ->and(($this->balances)())->toBe($before)
        ->and(StockMovement::query()->whereNotNull('reversed_movement_id')->count())->toBe(2);
});

it('void transfer ditolak bila barang di gudang tujuan sudah keluar', function () {
    $second = Warehouse::query()->create(['branch_id' => $this->branchId(), 'code' => 'UTAMA-2', 'name' => 'Gudang Belakang'])->id;
    $this->stockIn($this->product, '2026-12-01', '10', '1000');
    $transfer = $this->transfer($this->product, '2026-12-03', '4', $this->warehouseId(), $second);
    $this->stockOut($this->product, '2026-12-04', '3', $second);

    expect(fn () => ($this->void)($transfer))->toThrow(InventoryException::class)
        ->and($transfer->fresh()->status)->toBe(StockDocumentStatus::Posted);
});

it('void stok opname mengembalikan selisih', function () {
    $this->stockIn($this->product, '2026-12-01', '10', '1000');
    $before = ($this->balances)();
    $lines = app(FillStockOpnameLinesAction::class)->execute($this->owner, $this->warehouseId(), '2026-12-05');
    $lines[0]['physical_quantity'] = '7';
    $opname = app(PostStockOpnameAction::class)->execute($this->owner, app(SaveStockOpnameAction::class)->execute($this->owner, [
        'date' => '2026-12-05', 'warehouse_id' => $this->warehouseId(), 'lines' => $lines,
    ]));
    expect($this->stock($this->product)['qty'])->toBe('7.0000');

    ($this->void)($opname);

    expect($this->stock($this->product)['qty'])->toBe('10.0000')
        ->and(($this->balances)())->toBe($before);
});

it('void saldo awal stok membalik jurnal saldo awal', function () {
    $opening = $this->adjust('2026-12-01', [['product_id' => $this->product->id, 'direction' => 'in', 'quantity' => '5', 'unit_cost' => '2000']], kind: 'opening');
    expect(($this->balances)())->not->toBe([]);

    ($this->void)($opening);

    expect(($this->balances)())->toBe([])
        ->and($this->stock($this->product)['qty'])->toBe('0.0000');
});
