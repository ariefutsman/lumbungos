<?php

declare(strict_types=1);

use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Inventory\Enums\RecalculationStatus;
use App\Domain\Inventory\Exceptions\InventoryException;
use App\Domain\Inventory\Models\InventoryRecalculation;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Inventory\Services\InventorySettingsService;
use App\Domain\Period\Models\Period;
use Carbon\CarbonImmutable;

/*
 * PRD 7.6 & AC Fase 4: biaya rata-rata tertimbang, stok tidak boleh minus, transaksi mundur.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Jakarta'));
    $this->company = $this->createCompany();
    $this->actingAs($this->ownerOf($this->company));
    $this->inCompany($this->company);
    $this->product = $this->stockProduct();
});

function journalLines(Journal $journal): array
{
    return $journal->lines()->with('account')->get()
        ->map(fn ($line): array => [$line->account->code, $line->debit->toDecimalString(), $line->credit->toDecimalString()])
        ->all();
}

it('menghitung biaya rata-rata untuk urutan masuk-keluar-masuk', function () {
    $this->stockIn($this->product, '2026-12-01', '10', '1000');
    expect($this->stock($this->product))->toBe(['qty' => '10.0000', 'value' => '10000.00', 'avg' => '1000.000000']);

    $out = $this->stockOut($this->product, '2026-12-02', '4');
    expect($out->lines->first()->total_cost->toDecimalString())->toBe('4000.00')
        ->and($this->stock($this->product))->toBe(['qty' => '6.0000', 'value' => '6000.00', 'avg' => '1000.000000']);

    $this->stockIn($this->product, '2026-12-03', '6', '1500');
    expect($this->stock($this->product))->toBe(['qty' => '12.0000', 'value' => '15000.00', 'avg' => '1250.000000']);

    $this->stockOut($this->product, '2026-12-04', '2');
    expect($this->stock($this->product))->toBe(['qty' => '10.0000', 'value' => '12500.00', 'avg' => '1250.000000']);

    expect(StockMovement::query()->orderBy('id')->pluck('balance_value')->map->toDecimalString()->all())
        ->toBe(['10000.00', '6000.00', '15000.00', '12500.00']);
});

it('tidak menyisakan sen ketika stok dikeluarkan habis', function () {
    $this->stockIn($this->product, '2026-12-01', '3', '333.333333');
    expect($this->stock($this->product)['value'])->toBe('1000.00');

    $costs = collect(['1', '1', '1'])->map(fn (string $qty) => $this->stockOut($this->product, '2026-12-02', $qty)->lines->first()->total_cost->toDecimalString());

    expect($costs->all())->toBe(['333.33', '333.33', '333.34'])
        ->and($this->stock($this->product))->toBe(['qty' => '0.0000', 'value' => '0.00', 'avg' => '333.333333']);
});

it('menjurnal penyesuaian stok ke Persediaan dan Selisih Persediaan', function () {
    $in = $this->stockIn($this->product, '2026-12-01', '10', '1000');
    $out = $this->stockOut($this->product, '2026-12-02', '3');

    expect($in->number)->toBe('ADJ/PST/2026/12/00001')
        ->and($in->journal->reference)->toBe('ADJ/PST/2026/12/00001')
        ->and(journalLines($in->journal))->toBe([['1-1400', '10000.00', '0.00'], ['5-2000', '0.00', '10000.00']])
        ->and(journalLines($out->journal))->toBe([['5-2000', '3000.00', '0.00'], ['1-1400', '0.00', '3000.00']]);
});

it('mengonversi satuan ke satuan dasar', function () {
    $this->adjust('2026-12-01', [[
        'product_id' => $this->product->id,
        'unit_id' => $this->unitId('BOX'),
        'direction' => 'in',
        'quantity' => '2',
        'unit_cost' => '50000',
    ]]);

    expect($this->stock($this->product))->toBe(['qty' => '20.0000', 'value' => '100000.00', 'avg' => '5000.000000']);
});

it('memakai biaya rata-rata untuk penyesuaian masuk tanpa biaya, dan mewajibkan biaya bila belum ada', function () {
    expect(fn () => $this->stockIn($this->product, '2026-12-01', '5', null))
        ->toThrow(InventoryException::class, 'Biaya per satuan wajib diisi');

    $this->stockIn($this->product, '2026-12-01', '5', '2000');
    $this->stockIn($this->product, '2026-12-02', '5', null);

    expect($this->stock($this->product))->toBe(['qty' => '10.0000', 'value' => '20000.00', 'avg' => '2000.000000']);
});

it('menolak stok minus', function () {
    $this->stockIn($this->product, '2026-12-01', '5', '1000');

    expect(fn () => $this->stockOut($this->product, '2026-12-02', '6'))
        ->toThrow(InventoryException::class, 'Stok BRG-01 · Barang BRG-01 tidak cukup pada 02/12/2026. Tersedia 5.');

    expect($this->stock($this->product)['qty'])->toBe('5.0000')
        ->and(StockMovement::query()->count())->toBe(1);
});

it('menolak barang keluar mundur yang membuat stok sesudahnya minus', function () {
    $this->stockIn($this->product, '2026-12-01', '10', '1000');
    $this->stockOut($this->product, '2026-12-10', '8');

    expect(fn () => $this->stockOut($this->product, '2026-12-05', '5'))
        ->toThrow(InventoryException::class, 'Stok terendah sesudahnya 2');

    expect($this->stock($this->product)['qty'])->toBe('2.0000');
});

it('mengizinkan stok minus bila pengaturan aktif dan memakai biaya rata-rata terakhir', function () {
    app(InventorySettingsService::class)->setAllowNegativeStock(true);

    $this->stockIn($this->product, '2026-12-01', '2', '1000');
    $this->stockOut($this->product, '2026-12-02', '5');

    expect($this->stock($this->product))->toBe(['qty' => '-3.0000', 'value' => '-3000.00', 'avg' => '1000.000000']);

    $this->stockIn($this->product, '2026-12-03', '5', '1200');

    expect($this->stock($this->product))->toBe(['qty' => '2.0000', 'value' => '3000.00', 'avg' => '1500.000000']);
});

it('menghitung ulang biaya dan membuat jurnal koreksi setelah transaksi mundur', function () {
    $this->stockIn($this->product, '2026-12-01', '10', '1000');
    $out = $this->stockOut($this->product, '2026-12-10', '5');
    expect($out->lines->first()->total_cost->toDecimalString())->toBe('5000.00');

    $this->stockIn($this->product, '2026-12-05', '10', '2000');

    $recalculation = InventoryRecalculation::query()->sole();
    expect($recalculation->status)->toBe(RecalculationStatus::Done)
        ->and($recalculation->corrections_count)->toBe(1);

    $movement = StockMovement::query()->where('source_id', $out->id)->where('source_type', $out->getMorphClass())->sole();
    expect($movement->total_cost->toDecimalString())->toBe('7500.00')
        ->and($this->stock($this->product))->toBe(['qty' => '15.0000', 'value' => '22500.00', 'avg' => '1500.000000']);

    $correction = Journal::query()->where('reference', $out->number)->where('id', '!=', $out->journal_id)->sole();
    expect($correction->date->toDateString())->toBe('2026-12-10')
        ->and(journalLines($correction))->toBe([['5-2000', '2500.00', '0.00'], ['1-1400', '0.00', '2500.00']]);
});

it('membukukan saldo awal stok ke Saldo Awal Ekuitas', function () {
    $opening = $this->adjust('2026-12-01', [['product_id' => $this->product->id, 'quantity' => '4', 'unit_cost' => '2500']], kind: 'opening');

    expect(journalLines($opening->journal))->toBe([['1-1400', '10000.00', '0.00'], ['3-9000', '0.00', '10000.00']])
        ->and(StockMovement::query()->sole()->type->value)->toBe('opening');

    expect(fn () => $this->adjust('2026-12-01', [['product_id' => $this->product->id, 'quantity' => '1']], kind: 'opening'))
        ->toThrow(InventoryException::class, 'Biaya per satuan wajib diisi');
});

it('menolak produk jasa dan satuan yang tidak terdaftar', function () {
    $service = $this->stockProduct('JS-01', ['type' => 'service']);

    expect(fn () => $this->stockIn($service, '2026-12-01', '1', '1000'))
        ->toThrow(InventoryException::class, 'bukan barang stok');

    expect(fn () => $this->adjust('2026-12-01', [['product_id' => $this->product->id, 'unit_id' => $this->unitId('KG'), 'direction' => 'in', 'quantity' => '1', 'unit_cost' => '1']]))
        ->toThrow(InventoryException::class, 'Satuan tidak terdaftar');
});

it('menolak posting di periode tertutup', function () {
    Period::query()->whereDate('starts_on', '2026-11-01')->update(['status' => 'closed']);

    expect(fn () => $this->stockIn($this->product, '2026-11-20', '1', '1000'))
        ->toThrow(AccountingException::class);

    expect(StockMovement::query()->count())->toBe(0);
});
