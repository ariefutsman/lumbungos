<?php

declare(strict_types=1);

use App\Domain\Purchasing\Actions\ApplySupplierDepositAction;
use App\Domain\Purchasing\Actions\SavePurchaseReturnAction;
use App\Domain\Purchasing\Exceptions\PurchasingException;
use App\Domain\Purchasing\Services\PayableService;
use App\Domain\Sales\Enums\PaymentStatus;
use App\Domain\Sales\Models\Payment;
use App\Domain\Tenancy\Models\Plan;
use Carbon\CarbonImmutable;

/*
 * PRD 7.3 & 7.7: retur pembelian, pembayaran supplier, uang muka pembelian, kartu utang, umur utang.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Jakarta'));
    $this->company = $this->createCompany();
    $this->company->subscriptions()->update(['plan_id' => Plan::query()->where('code', 'bisnis')->value('id')]);
    $this->owner = $this->ownerOf($this->company);
    $this->actingAs($this->owner);
    $this->inCompany($this->company);

    $this->product = $this->stockProduct();
    $this->service = $this->serviceProduct();
    $this->vendor = $this->supplier('SUP-01', ['is_pkp' => true]);
    $this->payables = app(PayableService::class);
});

it('retur pembelian: stok keluar dengan biaya rata-rata, selisih ke Selisih Persediaan, utang berkurang', function () {
    $this->makePkp();
    $first = $this->bill($this->vendor, [
        'date' => '2026-12-01',
        'vat_rate_id' => $this->taxRateId('PPN12'),
        'lines' => [['product_id' => $this->product->id, 'quantity' => '10', 'unit_price' => '10000']],
    ]);
    $this->bill($this->vendor, ['date' => '2026-12-02', 'lines' => [['product_id' => $this->product->id, 'quantity' => '10', 'unit_price' => '12000']]]);
    $lineId = $first->lines->first()->id;

    $return = $this->purchaseReturn($first, '2026-12-05', [$lineId => '5']);

    // Nilai beli 50.000 + PPN 5.500; biaya rata-rata 5 × 11.000 = 55.000 → selisih 5.000 (debit).
    expect($return->number)->toBe('PR/PST/2026/12/00001')
        ->and($return->total->toDecimalString())->toBe('55500.00')
        ->and($return->debited_to_invoice->toDecimalString())->toBe('55500.00')
        ->and($this->journalRows($return->journal))->toEqualCanonicalizing([
            ['2-1100', '55500.00', '0.00'],
            ['5-2000', '5000.00', '0.00'],
            ['1-1500', '0.00', '5500.00'],
            ['1-1400', '0.00', '55000.00'],
        ])
        ->and($return->lines->first()->cost_amount->toDecimalString())->toBe('55000.00')
        ->and($this->stock($this->product))->toBe(['qty' => '15.0000', 'value' => '165000.00', 'avg' => '11000.000000'])
        ->and($first->refresh()->amount_due->toDecimalString())->toBe('55500.00')
        ->and($first->amount_returned->toDecimalString())->toBe('55500.00')
        ->and((string) $first->lines->first()->refresh()->returned_quantity)->toBe('5.0000');

    expect(fn () => $this->purchaseReturn($first, '2026-12-05', [$lineId => '6']))
        ->toThrow(PurchasingException::class, 'Qty retur');

    // Faktur lunas lalu diretur: kelebihan menjadi uang muka pembelian dan bisa dialokasikan ke faktur lain.
    $this->pay($this->vendor, '2026-12-06', '55500', [[$first, '55500']]);
    $full = $this->purchaseReturn($first, '2026-12-07', [$lineId => '5']);

    expect($full->debited_to_invoice->toDecimalString())->toBe('0.00')
        ->and($full->deposit_remaining->toDecimalString())->toBe('55500.00')
        ->and($this->journalRows($full->journal))->toContain(['1-1600', '55500.00', '0.00']);

    $next = $this->bill($this->vendor, ['date' => '2026-12-08', 'lines' => [['product_id' => $this->service->id, 'quantity' => '1', 'unit_price' => '30000']]]);
    $allocation = app(ApplySupplierDepositAction::class)->execute($this->owner, $full, ['date' => '2026-12-09', 'purchase_invoice_id' => $next->id, 'amount' => '30000']);

    expect($this->journalRows($allocation->journal))->toEqualCanonicalizing([
        ['2-1100', '30000.00', '0.00'],
        ['1-1600', '0.00', '30000.00'],
    ])
        ->and($next->refresh()->payment_status)->toBe(PaymentStatus::Paid)
        ->and($full->refresh()->deposit_remaining->toDecimalString())->toBe('25500.00');
});

it('retur barang non-stok mengkredit akun beban faktur asal; jasa tidak bisa diretur', function () {
    $supplies = $this->stockProduct('ATK-01', ['type' => 'non_stock']);
    $bill = $this->bill($this->vendor, ['lines' => [
        ['product_id' => $supplies->id, 'quantity' => '4', 'unit_price' => '2500'],
        ['product_id' => $this->service->id, 'quantity' => '1', 'unit_price' => '50000'],
    ]]);
    [$goods, $service] = $bill->lines->all();

    $return = $this->purchaseReturn($bill, '2026-12-03', [$goods->id => '1']);

    expect($return->warehouse_id)->toBeNull()
        ->and($this->journalRows($return->journal))->toEqualCanonicalizing([
            ['2-1100', '2500.00', '0.00'],
            ['6-9000', '0.00', '2500.00'],
        ]);

    expect(fn () => app(SavePurchaseReturnAction::class)->execute($this->owner, [
        'purchase_invoice_id' => $bill->id, 'date' => '2026-12-03', 'lines' => [['purchase_invoice_line_id' => $service->id, 'quantity' => '1']],
    ]))->toThrow(PurchasingException::class, 'jasa dan tidak bisa diretur');
});

it('pembayaran supplier: beberapa faktur, sebagian, dan kelebihan menjadi uang muka pembelian', function () {
    $a = $this->bill($this->vendor, ['date' => '2026-12-01', 'lines' => [['product_id' => $this->service->id, 'quantity' => '1', 'unit_price' => '100000']]]);
    $b = $this->bill($this->vendor, ['date' => '2026-12-02', 'lines' => [['product_id' => $this->service->id, 'quantity' => '1', 'unit_price' => '200000']]]);

    $payment = $this->pay($this->vendor, '2026-12-10', '350000', [[$a, '100000'], [$b, '150000']], '1-1201');

    expect($payment->deposit_amount->toDecimalString())->toBe('100000.00')
        ->and($payment->allocated_total->toDecimalString())->toBe('250000.00')
        ->and($this->journalRows($payment->journal))->toEqualCanonicalizing([
            ['2-1100', '250000.00', '0.00'],
            ['1-1600', '100000.00', '0.00'],
            ['1-1201', '0.00', '350000.00'],
        ])
        ->and($a->refresh()->payment_status)->toBe(PaymentStatus::Paid)
        ->and($b->refresh()->payment_status)->toBe(PaymentStatus::Partial)
        ->and($b->amount_due->toDecimalString())->toBe('50000.00')
        ->and(Payment::query()->receipts()->count())->toBe(0);

    app(ApplySupplierDepositAction::class)->execute($this->owner, $payment, ['date' => '2026-12-11', 'purchase_invoice_id' => $b->id, 'amount' => '50000']);

    expect($b->refresh()->payment_status)->toBe(PaymentStatus::Paid)
        ->and($payment->refresh()->deposit_remaining->toDecimalString())->toBe('50000.00')
        ->and($this->payables->outstanding($this->vendor)->toDecimalString())->toBe('0.00');

    expect(fn () => app(ApplySupplierDepositAction::class)->execute($this->owner, $payment, ['date' => '2026-12-09', 'purchase_invoice_id' => $b->id, 'amount' => '1']))
        ->toThrow(PurchasingException::class);
});

it('menolak pembayaran melebihi sisa utang atau uang dibayar, dan faktur supplier lain', function () {
    $bill = $this->bill($this->vendor, ['lines' => [['product_id' => $this->service->id, 'quantity' => '1', 'unit_price' => '100000']]]);
    $other = $this->supplier('SUP-02');

    expect(fn () => $this->pay($this->vendor, '2026-12-12', '200000', [[$bill, '150000']]))
        ->toThrow(PurchasingException::class, 'melebihi sisa utangnya')
        ->and(fn () => $this->pay($this->vendor, '2026-12-12', '50000', [[$bill, '100000']]))
        ->toThrow(PurchasingException::class, 'melebihi uang yang dibayarkan')
        ->and(fn () => $this->pay($other, '2026-12-12', '100000', [[$bill, '100000']]))
        ->toThrow(PurchasingException::class, 'supplier yang sama');
});

it('kartu utang dari buku besar dan umur utang per tanggal', function () {
    $this->bill($this->vendor, ['kind' => 'opening', 'branch_id' => $this->branchId(), 'opening_amount' => '500000', 'date' => '2026-10-01', 'due_date' => '2026-10-31', 'warehouse_id' => null]);
    $bill = $this->bill($this->vendor, ['date' => '2026-12-01', 'lines' => [['product_id' => $this->service->id, 'quantity' => '1', 'unit_price' => '300000']]]);
    $this->pay($this->vendor, '2026-12-12', '200000', [[$bill, '200000']]);
    $this->bill($this->supplier('SUP-02'), ['lines' => [['product_id' => $this->service->id, 'quantity' => '1', 'unit_price' => '999000']]]);

    $card = $this->payables->card($this->vendor, CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-31'));

    expect($card['opening']->toDecimalString())->toBe('500000.00')
        ->and($card['rows']->map(fn ($row) => [$row->debit->toDecimalString(), $row->credit->toDecimalString(), $row->balance->toDecimalString()])->all())->toBe([
            ['0.00', '300000.00', '800000.00'],
            ['200000.00', '0.00', '600000.00'],
        ])
        ->and($card['closing']->toDecimalString())->toBe('600000.00')
        ->and($this->payables->outstanding($this->vendor)->toDecimalString())->toBe('600000.00');

    $row = $this->payables->aging(CarbonImmutable::parse('2026-12-15'))->firstWhere('supplier.id', $this->vendor->id);

    expect(collect($row['buckets'])->map->toDecimalString()->all())->toBe([
        'current' => '100000.00', 'd1_30' => '0.00', 'd31_60' => '500000.00', 'd61_90' => '0.00', 'over_90' => '0.00',
    ])
        ->and($row['total']->toDecimalString())->toBe('600000.00');

    // Per tanggal sebelum pembayaran: faktur Desember masih 300.000.
    $before = $this->payables->aging(CarbonImmutable::parse('2026-12-11'))->firstWhere('supplier.id', $this->vendor->id);
    expect($before['buckets']['current']->toDecimalString())->toBe('300000.00');
});
