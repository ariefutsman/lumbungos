<?php

declare(strict_types=1);

use App\Domain\Reporting\DTOs\ReportDocument;
use App\Domain\Reporting\Services\FinancialStatementService;
use App\Domain\Reporting\Services\InventoryReportService;
use App\Domain\Reporting\Services\ReportRegistry;
use App\Domain\Reporting\Services\TaxReportService;
use App\Domain\Reporting\Support\ReportFilters;
use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Plan;
use App\Domain\Tenancy\Models\Warehouse;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;

/*
 * Laporan operasional & pajak dari dokumen nyata: skenario 15.1 dan 15.5 diverifikasi lewat laporan (AC Fase 11).
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Jakarta'));
    $this->company = $this->createCompany();
    $this->company->subscriptions()->update(['plan_id' => Plan::query()->where('code', 'bisnis')->value('id')]);
    $this->extendSubscription($this->company);
    $this->owner = $this->ownerOf($this->company);
    $this->actingAs($this->owner);
    $this->inCompany($this->company);

    $this->product = $this->stockProduct();
    $this->vendor = $this->supplier('SUP-01', ['is_pkp' => true]);
    $this->buyer = $this->customer();
});

/**
 * Baris laporan → [label => sel] (tanpa baris total).
 *
 * @return array<string, list<mixed>>
 */
function reportRows(ReportDocument $document, int $section = 0): array
{
    return collect($document->sections[$section]->rows)
        ->filter(fn ($row) => $row->style->value === 'normal')
        ->mapWithKeys(fn ($row) => [(string) $row->cells[0] => array_map(fn ($cell) => $cell instanceof Money ? $cell->toDecimalString() : $cell, $row->cells)])
        ->all();
}

function buildReport(string $key, array $filters, $user): ReportDocument
{
    return app(ReportRegistry::class)->get($key)->document(ReportFilters::of($filters), $user);
}

it('skenario 15.1 lewat laporan: stok 6 @ 10.000, laba kotor 20.000, PPN keluaran & masukan, piutang 0', function () {
    $this->makePkp();
    $bill = $this->bill($this->vendor, [
        'vat_rate_id' => $this->taxRateId('PPN12'),
        'tax_invoice_number' => '010.000-26.00000001',
        'lines' => [['product_id' => $this->product->id, 'quantity' => '10', 'unit_price' => '10000']],
    ]);
    $invoice = $this->invoice($this->buyer, [
        'vat_rate_id' => $this->taxRateId('PPN12'),
        'lines' => [['product_id' => $this->product->id, 'quantity' => '4', 'unit_price' => '15000']],
    ]);
    $this->receive($this->buyer, '2026-12-12', '66600', [[$invoice, '66600']]);
    $range = ['from' => '2026-12-01', 'until' => '2026-12-31'];

    $income = app(FinancialStatementService::class)->incomeStatement(CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-31'));
    expect($income->grossProfit()->toDecimalString())->toBe('20000.00');

    $value = reportRows(buildReport('nilai-persediaan', ['as_of' => '2026-12-31'], $this->owner));
    expect($value[$this->product->label()][2])->toBe('6.0000')
        ->and($value[$this->product->label()][4])->toBe('10000.00')
        ->and($value[$this->product->label()][5])->toBe('60000.00');

    $movement = reportRows(buildReport('pergerakan-stok', $range, $this->owner));
    expect(array_slice($movement[$this->product->label()], 2, 4))->toBe(['0', '10.0000', '4.0000', '6.0000']);

    $vat = app(TaxReportService::class)->vatByMonth(CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-31'), null);
    expect($vat['2026-12']['output']->toDecimalString())->toBe('6600.00')
        ->and($vat['2026-12']['input']->toDecimalString())->toBe('11000.00');
    expect(reportRows(buildReport('rekap-ppn', $range, $this->owner))['Desember 2026'][4])->toBe('Lebih bayar');

    $list = buildReport('faktur-pajak', $range, $this->owner);
    expect(reportRows($list, 1)['2026-12-15'] ?? collect(reportRows($list, 1))->first())->toContain('010.000-26.00000001');

    expect(reportRows(buildReport('umur-piutang', ['as_of' => '2026-12-31'], $this->owner)))->toBe([]);

    $sales = reportRows(buildReport('penjualan', [...$range, 'group' => 'product'], $this->owner));
    expect($sales[$this->product->label()][1])->toBe(1)
        ->and($sales[$this->product->label()][3])->toBe('60000.00');
});

it('skenario 15.5 lewat laporan: transfer antar gudang beda cabang, nilai total tetap, per cabang berubah', function () {
    $bandung = Branch::query()->create(['code' => 'BDG', 'name' => 'Bandung']);
    $remote = Warehouse::query()->create(['branch_id' => $bandung->id, 'code' => 'BDG-01', 'name' => 'Gudang Bandung'])->id;
    $main = $this->warehouseId();
    $this->stockIn($this->product, '2026-12-01', '10', '1000');

    $before = buildReport('nilai-persediaan', ['as_of' => '2026-12-31'], $this->owner);
    $this->transfer($this->product, '2026-12-02', '4', $main, $remote);
    $after = buildReport('nilai-persediaan', ['as_of' => '2026-12-31'], $this->owner);

    $total = fn (ReportDocument $document) => collect($document->sections[0]->rows)->last()->cells[5]->toDecimalString();
    expect($total($after))->toBe($total($before))->and($total($after))->toBe('10000.00');

    $positions = app(InventoryReportService::class)->positionsAt(CarbonImmutable::parse('2026-12-31'), [$main, $remote])->keyBy('warehouse_id');
    expect((string) $positions[$main]->balance_value)->toBe('6000.00')
        ->and((string) $positions[$remote]->balance_value)->toBe('4000.00');

    // Neraca per cabang: persediaan Pusat turun 4.000, Bandung naik 4.000; total semua cabang tetap.
    $sheet = fn (?array $branches) => app(FinancialStatementService::class)->balanceSheet(CarbonImmutable::parse('2026-12-31'), $branches);
    expect($sheet(null)->totalAssets()->toDecimalString())->toBe('10000.00')
        ->and($sheet([$this->branchId()])->totalAssets()->toDecimalString())->toBe('6000.00')
        ->and($sheet([$bandung->id])->totalAssets()->toDecimalString())->toBe('4000.00')
        ->and($sheet([$bandung->id])->isBalanced())->toBeTrue()
        ->and($sheet(null)->isBalanced())->toBeTrue();
});

it('laporan penjualan: DPP setelah diskon tanpa PPN, dikurangi retur, per pelanggan dan per kasir', function () {
    $this->makePkp();
    $this->stockIn($this->product, '2026-12-01', '20', '5000');
    $other = $this->customer('PLG-02');

    $first = $this->invoice($this->buyer, [
        'vat_rate_id' => $this->taxRateId('PPN12'),
        'lines' => [['product_id' => $this->product->id, 'quantity' => '4', 'unit_price' => '15000', 'discount' => '5000']],
    ]);
    $this->invoice($other, ['lines' => [['product_id' => $this->product->id, 'quantity' => '2', 'unit_price' => '10000']]]);
    $this->salesReturn($first, '2026-12-14', [$first->lines->first()->id => '1']);

    $byCustomer = reportRows(buildReport('penjualan', ['from' => '2026-12-01', 'until' => '2026-12-31', 'group' => 'customer'], $this->owner));
    $return = $first->refresh()->returns()->sole()->dpp->toDecimalString();

    expect($byCustomer[$this->buyer->code.' · '.$this->buyer->name][2])->toBe('55000.00')
        ->and($byCustomer[$this->buyer->code.' · '.$this->buyer->name][3])->toBe($return)
        ->and($byCustomer[$other->code.' · '.$other->name][4])->toBe('20000.00');

    // Kasir: hanya faktur buatannya; owner yang membuat faktur di atas.
    $cashier = $this->addMember($this->company, CompanyRole::Cashier, [$this->branchId()]);
    $this->actingAs($cashier);
    $this->invoice($other, [
        'kind' => 'cash', 'date' => '2026-12-15', 'cash_bank_account_id' => $this->cashBankId(),
        'lines' => [['product_id' => $this->product->id, 'quantity' => '1', 'unit_price' => '7000']],
    ]);

    $own = buildReport('penjualan', ['from' => '2026-12-01', 'until' => '2026-12-31', 'group' => 'cashier'], $cashier);
    expect(array_keys(reportRows($own)))->toBe([$cashier->name])
        ->and(reportRows($own)[$cashier->name][4])->toBe('7000.00');

    $all = reportRows(buildReport('penjualan', ['from' => '2026-12-01', 'until' => '2026-12-31', 'group' => 'cashier'], $this->owner));
    expect($all)->toHaveKeys([$cashier->name, $this->owner->name]);
});

it('laporan pembelian per supplier dikurangi retur', function () {
    $bill = $this->bill($this->vendor, ['lines' => [['product_id' => $this->product->id, 'quantity' => '10', 'unit_price' => '10000']]]);
    $this->purchaseReturn($bill, '2026-12-14', [$bill->lines->first()->id => '2']);

    $rows = reportRows(buildReport('pembelian', ['from' => '2026-12-01', 'until' => '2026-12-31', 'group' => 'supplier'], $this->owner));
    expect($rows[$this->vendor->code.' · '.$this->vendor->name][2])->toBe('100000.00')
        ->and($rows[$this->vendor->code.' · '.$this->vendor->name][4])->toBe('80000.00');
});

it('rekap PPh: dipotong pelanggan (tunai & penerimaan kredit) dan yang kita potong', function () {
    $service = $this->serviceProduct();
    $credit = $this->invoice($this->buyer, [
        'withholding_rate_id' => $this->taxRateId('PPH23-2'),
        'lines' => [['product_id' => $service->id, 'quantity' => '1', 'unit_price' => '1000000']],
    ]);
    $this->receive($this->buyer, '2026-12-12', '980000', [[$credit, '1000000', '20000']]);
    $this->invoice($this->buyer, [
        'kind' => 'cash', 'cash_bank_account_id' => $this->cashBankId('1-1201'),
        'withholding_rate_id' => $this->taxRateId('PPH23-2'),
        'lines' => [['product_id' => $service->id, 'quantity' => '1', 'unit_price' => '500000']],
    ]);

    $data = app(TaxReportService::class)->withholdings(CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-31'), null);
    expect(collect($data['withheld_by_others'])->map(fn ($row) => $row['amount']->toDecimalString())->sort()->values()->all())->toBe(['10000.00', '20000.00'])
        ->and($data['withheld_by_us'])->toBe([]);

    $document = buildReport('rekap-pph', ['from' => '2026-12-01', 'until' => '2026-12-31'], $this->owner);
    $subtotal = collect($document->sections[0]->rows)->last();
    expect($subtotal->cells[6]->toDecimalString())->toBe('30000.00');
});

it('stok di bawah minimum dan kas harian', function () {
    $this->product->update(['min_stock' => '5']);
    $this->stockIn($this->product, '2026-12-01', '3', '1000');
    $this->postJournal('2026-12-10', [['1-1101', '500000', '0'], ['3-1000', '0', '500000']]);
    $this->postJournal('2026-12-11', [['6-1000', '200000', '0'], ['1-1101', '0', '200000']]);

    $low = reportRows(buildReport('stok-minimum', [], $this->owner));
    expect($low[$this->product->label()][3])->toBe('2.0000');

    $cash = buildReport('kas-harian', ['from' => '2026-12-10', 'until' => '2026-12-11'], $this->owner);
    $rows = reportRows($cash);
    expect($rows['10/12/2026'][2])->toBe('500000.00')
        ->and($rows['11/12/2026'][4])->toBe('300000.00')
        ->and(collect($cash->sections[0]->rows)->last()->cells[4]->toDecimalString())->toBe('300000.00');
});
