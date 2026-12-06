<?php

declare(strict_types=1);

use App\Domain\Sales\Enums\PaymentStatus;
use App\Domain\Sales\Enums\SalesDocumentStatus;
use App\Domain\Sales\Services\ReceivableService;
use App\Domain\Tenancy\Models\Plan;
use Carbon\CarbonImmutable;

/*
 * PRD 7.2: jurnal otomatis faktur kredit/tunai, penerimaan, dan status pembayaran.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Jakarta'));
    $this->company = $this->createCompany();
    $this->company->subscriptions()->update(['plan_id' => Plan::query()->where('code', 'bisnis')->value('id')]);
    $this->owner = $this->ownerOf($this->company);
    $this->actingAs($this->owner);
    $this->inCompany($this->company);

    $this->product = $this->stockProduct();
    $this->buyer = $this->customer();
});

it('skenario 15.1: siklus dagang dasar dengan PPN', function () {
    $this->makePkp();
    // Pembelian baru ada di Fase 6: stok masuk lewat penyesuaian 10 @ 10.000.
    $this->stockIn($this->product, '2026-12-01', '10', '10000');

    $invoice = $this->invoice($this->buyer, [
        'vat_rate_id' => $this->taxRateId('PPN12'),
        'lines' => [['product_id' => $this->product->id, 'quantity' => '4', 'unit_price' => '15000']],
    ]);

    expect($invoice->status)->toBe(SalesDocumentStatus::Posted)
        ->and($invoice->number)->toBe('INV/PST/2026/12/00001')
        ->and($invoice->total->toDecimalString())->toBe('66600.00')
        ->and($invoice->vat->toDecimalString())->toBe('6600.00')
        ->and($invoice->payment_status)->toBe(PaymentStatus::Unpaid)
        ->and($invoice->due_date->toDateString())->toBe('2027-01-09')
        ->and($this->journalRows($invoice->journal))->toEqualCanonicalizing([
            ['1-1300', '66600.00', '0.00'],
            ['5-1000', '40000.00', '0.00'],
            ['2-1200', '0.00', '6600.00'],
            ['4-1000', '0.00', '60000.00'],
            ['1-1400', '0.00', '40000.00'],
        ])
        ->and($this->stock($this->product))->toBe(['qty' => '6.0000', 'value' => '60000.00', 'avg' => '10000.000000'])
        ->and($invoice->lines->first()->cogs_amount->toDecimalString())->toBe('40000.00');

    $receipt = $this->receive($this->buyer, '2026-12-12', '66600', [[$invoice, '66600']]);

    expect($receipt->number)->toBe('RCV/PST/2026/12/00001')
        ->and($this->journalRows($receipt->journal))->toEqualCanonicalizing([
            ['1-1101', '66600.00', '0.00'],
            ['1-1300', '0.00', '66600.00'],
        ])
        ->and($invoice->refresh()->payment_status)->toBe(PaymentStatus::Paid)
        ->and($invoice->amount_due->toDecimalString())->toBe('0.00')
        ->and(app(ReceivableService::class)->outstanding($this->buyer)->toDecimalString())->toBe('0.00');
});

it('skenario 15.4: PPh 23 dipotong pelanggan pada penerimaan', function () {
    $service = $this->serviceProduct();

    $invoice = $this->invoice($this->buyer, [
        'withholding_rate_id' => $this->taxRateId('PPH23-2'),
        'lines' => [['product_id' => $service->id, 'quantity' => '1', 'unit_price' => '1000000']],
    ]);

    expect($invoice->total->toDecimalString())->toBe('1000000.00')
        ->and($invoice->withholding->toDecimalString())->toBe('20000.00')
        ->and($this->journalRows($invoice->journal))->toEqualCanonicalizing([
            ['1-1300', '1000000.00', '0.00'],
            ['4-1000', '0.00', '1000000.00'],
        ]);

    $receipt = $this->receive($this->buyer, '2026-12-12', '980000', [[$invoice, '1000000', '20000']]);

    expect($this->journalRows($receipt->journal))->toEqualCanonicalizing([
        ['1-1101', '980000.00', '0.00'],
        ['1-1700', '20000.00', '0.00'],
        ['1-1300', '0.00', '1000000.00'],
    ])->and($invoice->refresh()->payment_status)->toBe(PaymentStatus::Paid);
});

it('faktur tunai langsung lunas ke kas yang dipilih, PPh dipotong ke pajak dibayar di muka', function () {
    $service = $this->serviceProduct();

    $invoice = $this->invoice($this->buyer, [
        'kind' => 'cash',
        'cash_bank_account_id' => $this->cashBankId('1-1201'),
        'withholding_rate_id' => $this->taxRateId('PPH23-2'),
        'lines' => [['product_id' => $service->id, 'quantity' => '1', 'unit_price' => '1000000']],
    ]);

    expect($invoice->payment_status)->toBe(PaymentStatus::Paid)
        ->and($invoice->due_date->toDateString())->toBe('2026-12-10')
        ->and($this->journalRows($invoice->journal))->toEqualCanonicalizing([
            ['1-1201', '980000.00', '0.00'],
            ['1-1700', '20000.00', '0.00'],
            ['4-1000', '0.00', '1000000.00'],
        ]);
});

it('mengubah status pembayaran: belum bayar, sebagian, lunas, dan kelebihan ke uang muka', function () {
    $service = $this->serviceProduct();
    $invoice = $this->invoice($this->buyer, ['lines' => [['product_id' => $service->id, 'quantity' => '1', 'unit_price' => '1000000']]]);

    $this->receive($this->buyer, '2026-12-11', '400000', [[$invoice, '400000']]);
    expect($invoice->refresh()->payment_status)->toBe(PaymentStatus::Partial)
        ->and($invoice->amount_due->toDecimalString())->toBe('600000.00');

    $receipt = $this->receive($this->buyer, '2026-12-12', '700000', [[$invoice, '600000']]);
    expect($invoice->refresh()->payment_status)->toBe(PaymentStatus::Paid)
        ->and($receipt->deposit_remaining->toDecimalString())->toBe('100000.00')
        ->and($this->journalRows($receipt->journal))->toEqualCanonicalizing([
            ['1-1101', '700000.00', '0.00'],
            ['1-1300', '0.00', '600000.00'],
            ['2-1700', '0.00', '100000.00'],
        ]);
});

it('diskon dicatat neto dan saldo awal piutang ke ekuitas saldo awal', function () {
    $service = $this->serviceProduct();
    $invoice = $this->invoice($this->buyer, ['lines' => [['product_id' => $service->id, 'quantity' => '2', 'unit_price' => '50000', 'discount_percent' => '10']]]);

    expect($invoice->total->toDecimalString())->toBe('90000.00')
        ->and($this->journalRows($invoice->journal))->toEqualCanonicalizing([
            ['1-1300', '90000.00', '0.00'],
            ['4-1000', '0.00', '90000.00'],
        ]);

    $opening = $this->invoice($this->buyer, ['kind' => 'opening', 'branch_id' => $this->branchId(), 'opening_amount' => '250000', 'date' => '2026-12-01', 'warehouse_id' => null]);

    expect($opening->kind->value)->toBe('opening')
        ->and($this->journalRows($opening->journal))->toEqualCanonicalizing([
            ['1-1300', '250000.00', '0.00'],
            ['3-9000', '0.00', '250000.00'],
        ]);
});
