<?php

declare(strict_types=1);

use App\Domain\Accounting\Models\Journal;
use App\Domain\Inventory\Actions\DeleteStockDocumentAction;
use App\Domain\Inventory\Actions\FillStockOpnameLinesAction;
use App\Domain\Inventory\Actions\PostStockAdjustmentAction;
use App\Domain\Inventory\Actions\PostStockOpnameAction;
use App\Domain\Inventory\Actions\SaveStockAdjustmentAction;
use App\Domain\Inventory\Actions\SaveStockOpnameAction;
use App\Domain\Inventory\Actions\SaveStockTransferAction;
use App\Domain\Inventory\Enums\StockDocumentStatus;
use App\Domain\Inventory\Exceptions\InventoryException;
use App\Domain\Inventory\Models\StockAdjustment;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Plan;
use App\Domain\Tenancy\Models\Warehouse;
use App\Domain\Tenancy\Services\CurrentCompany;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;

/*
 * PRD 7.6: transfer antar gudang (nilai tetap), stok opname, draft/posting, akses cabang.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Jakarta'));
    $this->company = $this->createCompany();
    $this->company->subscriptions()->update(['plan_id' => Plan::query()->where('code', 'bisnis')->value('id')]);
    $this->owner = $this->ownerOf($this->company);
    $this->actingAs($this->owner);
    $this->inCompany($this->company);

    $this->bandung = Branch::query()->create(['code' => 'BDG', 'name' => 'Bandung']);
    $this->main = $this->warehouseId();
    $this->second = Warehouse::query()->create(['branch_id' => $this->branchId(), 'code' => 'UTAMA-2', 'name' => 'Gudang Belakang'])->id;
    $this->remote = Warehouse::query()->create(['branch_id' => $this->bandung->id, 'code' => 'BDG-01', 'name' => 'Gudang Bandung'])->id;
    $this->product = $this->stockProduct();
});

function totalStockValue(): string
{
    return StockMovement::query()->get()
        ->reduce(fn ($carry, StockMovement $movement) => $movement->isIncoming() ? $carry->plus($movement->total_cost) : $carry->minus($movement->total_cost), Money::zero())
        ->toDecimalString();
}

it('memindahkan stok antar gudang satu cabang tanpa jurnal dan tanpa mengubah total nilai', function () {
    $this->stockIn($this->product, '2026-12-01', '3', '333.333333');
    $this->stockIn($this->product, '2026-12-01', '7', '1000');
    $before = totalStockValue();

    $transfer = $this->transfer($this->product, '2026-12-02', '4', $this->main, $this->second);

    expect($transfer->status)->toBe(StockDocumentStatus::Posted)
        ->and($transfer->number)->toBe('ST/PST/2026/12/00001')
        ->and($transfer->journal_id)->toBeNull()
        ->and(totalStockValue())->toBe($before)
        ->and($this->stock($this->product, $this->main)['qty'])->toBe('6.0000')
        ->and($this->stock($this->product, $this->second))->toBe(['qty' => '4.0000', 'value' => $transfer->lines->first()->total_cost->toDecimalString(), 'avg' => '800.000000']);

    $in = StockMovement::query()->where('type', 'transfer_in')->sole();
    expect($in->paired_movement_id)->toBe(StockMovement::query()->where('type', 'transfer_out')->value('id'));
});

it('menjurnal transfer antar cabang ke akun persediaan per cabang', function () {
    $this->stockIn($this->product, '2026-12-01', '10', '1000');

    $transfer = $this->transfer($this->product, '2026-12-02', '4', $this->main, $this->remote);
    $lines = $transfer->journal->lines()->with('account')->get();

    expect($lines->map(fn ($line) => [$line->account->code, $line->branch_id, $line->debit->toDecimalString(), $line->credit->toDecimalString()])->all())
        ->toBe([
            ['1-1400', $this->bandung->id, '4000.00', '0.00'],
            ['1-1400', $this->branchId(), '0.00', '4000.00'],
        ])
        ->and($this->stock($this->product, $this->main)['value'])->toBe('6000.00')
        ->and($this->stock($this->product, $this->remote)['value'])->toBe('4000.00');
});

it('menolak transfer ke gudang yang sama dan melebihi stok', function () {
    $this->stockIn($this->product, '2026-12-01', '2', '1000');

    expect(fn () => $this->transfer($this->product, '2026-12-02', '1', $this->main, $this->main))
        ->toThrow(InventoryException::class, 'Gudang asal dan gudang tujuan harus berbeda.');

    expect(fn () => $this->transfer($this->product, '2026-12-02', '3', $this->main, $this->second))
        ->toThrow(InventoryException::class, 'tidak cukup');

    expect($this->stock($this->product, $this->second)['qty'])->toBe('0.0000');
});

it('ikut mengoreksi biaya gudang tujuan setelah transaksi mundur di gudang asal', function () {
    $this->stockIn($this->product, '2026-12-01', '10', '1000');
    $transfer = $this->transfer($this->product, '2026-12-10', '5', $this->main, $this->remote);

    $this->stockIn($this->product, '2026-12-05', '10', '2000');

    expect($transfer->lines->first()->total_cost->toDecimalString())->toBe('5000.00')
        ->and(StockMovement::query()->where('type', 'transfer_out')->sole()->total_cost->toDecimalString())->toBe('7500.00')
        ->and($this->stock($this->product, $this->remote))->toBe(['qty' => '5.0000', 'value' => '7500.00', 'avg' => '1500.000000'])
        ->and($this->stock($this->product, $this->main)['value'])->toBe('22500.00');

    $correction = Journal::query()->where('reference', $transfer->number)->where('id', '!=', $transfer->journal_id)->sole();
    expect($correction->total_amount->toDecimalString())->toBe('2500.00');
});

it('mengisi stok sistem lalu membukukan selisih opname', function () {
    $other = $this->stockProduct('BRG-02');
    $this->stockIn($this->product, '2026-12-01', '10', '1000');
    $this->stockIn($other, '2026-12-01', '5', '2000');

    $lines = app(FillStockOpnameLinesAction::class)->execute($this->owner, $this->main, '2026-12-05');
    expect(collect($lines)->pluck('system_quantity', 'product_id')->all())->toBe([$this->product->id => '10.0000', $other->id => '5.0000']);

    $lines[0]['physical_quantity'] = '8';
    $lines[1]['physical_quantity'] = '6';

    $draft = app(SaveStockOpnameAction::class)->execute($this->owner, ['date' => '2026-12-05', 'warehouse_id' => $this->main, 'lines' => $lines]);

    // Ada mutasi sesudah draft dibuat: stok sistem dihitung ulang saat posting.
    $this->stockOut($this->product, '2026-12-04', '1');

    $opname = app(PostStockOpnameAction::class)->execute($this->owner, $draft);
    $posted = $opname->lines()->get();

    expect($posted->pluck('system_quantity')->all())->toBe(['9.0000', '5.0000'])
        ->and($posted->pluck('difference')->all())->toBe(['-1.0000', '1.0000'])
        ->and($posted->pluck('total_cost')->all())->toBe(['-1000.00', '2000.00'])
        ->and($this->stock($this->product)['qty'])->toBe('8.0000')
        ->and($this->stock($other)['qty'])->toBe('6.0000')
        ->and($opname->journal->lines()->with('account')->get()->map(fn ($line) => [$line->account->code, $line->debit->toDecimalString(), $line->credit->toDecimalString()])->all())
        ->toBe([['1-1400', '1000.00', '0.00'], ['5-2000', '0.00', '1000.00']]);
});

it('hanya mengizinkan draft diubah atau dihapus', function () {
    $draft = app(SaveStockAdjustmentAction::class)->execute($this->owner, [
        'date' => '2026-12-01',
        'warehouse_id' => $this->main,
        'lines' => [['product_id' => $this->product->id, 'unit_id' => $this->unitId('PCS'), 'direction' => 'in', 'quantity' => '1', 'unit_cost' => '10']],
    ]);

    expect($draft->number)->toBeNull()
        ->and(StockMovement::query()->count())->toBe(0);

    app(PostStockAdjustmentAction::class)->execute($this->owner, $draft);

    expect(fn () => app(PostStockAdjustmentAction::class)->execute($this->owner, $draft))->toThrow(InventoryException::class, 'sudah diposting')
        ->and(fn () => app(DeleteStockDocumentAction::class)->execute($this->owner, $draft))->toThrow(InventoryException::class, 'sudah diposting');

    $other = app(SaveStockAdjustmentAction::class)->execute($this->owner, [
        'date' => '2026-12-01',
        'warehouse_id' => $this->main,
        'lines' => [['product_id' => $this->product->id, 'unit_id' => $this->unitId('PCS'), 'direction' => 'out', 'quantity' => '1']],
    ]);
    app(DeleteStockDocumentAction::class)->execute($this->owner, $other);

    expect(StockAdjustment::query()->count())->toBe(1);
});

it('menolak gudang cabang yang tidak bisa diakses user', function () {
    $accountant = $this->addMember($this->company, CompanyRole::Accountant, [$this->bandung->id]);
    app(CurrentCompany::class)->set($this->company);

    expect(fn () => app(SaveStockTransferAction::class)->execute($accountant, [
        'date' => '2026-12-01',
        'warehouse_id' => $this->remote,
        'to_warehouse_id' => $this->main,
        'lines' => [['product_id' => $this->product->id, 'unit_id' => $this->unitId('PCS'), 'quantity' => '1']],
    ]))->toThrow(InventoryException::class, 'Anda tidak punya akses ke gudang Gudang Utama.');
});
