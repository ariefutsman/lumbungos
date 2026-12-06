<?php

declare(strict_types=1);

use App\Domain\Accounting\Models\Journal;
use App\Domain\Inventory\Actions\SaveProductCategoryAction;
use App\Domain\Inventory\Models\InventoryRecalculation;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Purchasing\Actions\PostPurchaseInvoiceAction;
use App\Domain\Purchasing\Actions\SavePurchaseInvoiceAction;
use App\Domain\Purchasing\Exceptions\PurchasingException;
use App\Domain\Sales\Enums\PaymentStatus;
use App\Domain\Sales\Enums\SalesDocumentStatus;
use App\Domain\Tenancy\Models\Plan;
use Carbon\CarbonImmutable;

/*
 * PRD 7.3: jurnal otomatis faktur pembelian, PPN masukan, biaya tambahan, PPh dipotong, dan biaya rata-rata.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Jakarta'));
    $this->company = $this->createCompany();
    $this->company->subscriptions()->update(['plan_id' => Plan::query()->where('code', 'bisnis')->value('id')]);
    $this->owner = $this->ownerOf($this->company);
    $this->actingAs($this->owner);
    $this->inCompany($this->company);

    $this->product = $this->stockProduct();
    $this->vendor = $this->supplier('SUP-01', ['is_pkp' => true]);
});

it('skenario 15.1: beli 10 @ 10.000 + PPN, jual 4, PPN masukan dan keluaran tercatat', function () {
    $this->makePkp();

    $bill = $this->bill($this->vendor, [
        'vat_rate_id' => $this->taxRateId('PPN12'),
        'reference' => 'INV-SUP-778',
        'lines' => [['product_id' => $this->product->id, 'quantity' => '10', 'unit_price' => '10000']],
    ]);

    expect($bill->status)->toBe(SalesDocumentStatus::Posted)
        ->and($bill->number)->toBe('BILL/PST/2026/12/00001')
        ->and($bill->dpp->toDecimalString())->toBe('100000.00')
        ->and($bill->vat->toDecimalString())->toBe('11000.00')
        ->and($bill->payable->toDecimalString())->toBe('111000.00')
        ->and($bill->payment_status)->toBe(PaymentStatus::Unpaid)
        ->and($bill->due_date->toDateString())->toBe('2026-12-31')
        ->and($this->journalRows($bill->journal))->toEqualCanonicalizing([
            ['1-1400', '100000.00', '0.00'],
            ['1-1500', '11000.00', '0.00'],
            ['2-1100', '0.00', '111000.00'],
        ])
        ->and($this->stock($this->product))->toBe(['qty' => '10.0000', 'value' => '100000.00', 'avg' => '10000.000000'])
        ->and($this->product->refresh()->last_purchase_price->toDecimalString())->toBe('10000.00')
        ->and($bill->taxes()->sole()->amount->toDecimalString())->toBe('11000.00');

    $payableLine = $bill->journal->lines()->where('credit', '>', 0)->sole();
    expect($payableLine->partner_id)->toBe($this->vendor->id)
        ->and($payableLine->partner_type)->toBe($this->vendor->getMorphClass());

    $invoice = $this->invoice($this->customer(), [
        'vat_rate_id' => $this->taxRateId('PPN12'),
        'lines' => [['product_id' => $this->product->id, 'quantity' => '4', 'unit_price' => '15000']],
    ]);

    expect($invoice->vat->toDecimalString())->toBe('6600.00')
        ->and($invoice->lines->first()->cogs_amount->toDecimalString())->toBe('40000.00')
        ->and($this->stock($this->product))->toBe(['qty' => '6.0000', 'value' => '60000.00', 'avg' => '10000.000000']);

    $payment = $this->pay($this->vendor, '2026-12-12', '111000', [[$bill, '111000']]);

    expect($payment->number)->toBe('PAY/PST/2026/12/00001')
        ->and($this->journalRows($payment->journal))->toEqualCanonicalizing([
            ['2-1100', '111000.00', '0.00'],
            ['1-1101', '0.00', '111000.00'],
        ])
        ->and($bill->refresh()->payment_status)->toBe(PaymentStatus::Paid)
        ->and($bill->amount_due->toDecimalString())->toBe('0.00');

    // PPN Masukan 11.000 (debit) dan PPN Keluaran 6.600 (kredit) di buku besar.
    $balance = fn (string $code): string => (string) Journal::query()->join('journal_lines', 'journal_lines.journal_id', '=', 'journals.id')
        ->where('journal_lines.account_id', $this->accountId($code))->selectRaw('SUM(debit - credit) AS b')->value('b');
    expect($balance('1-1500'))->toBe('11000.00')
        ->and($balance('2-1200'))->toBe('-6600.00');
});

it('skenario 15.2: dua pembelian dengan harga berbeda menghasilkan rata-rata 11.000 dan HPP 55.000', function () {
    $this->bill($this->vendor, ['date' => '2026-12-01', 'lines' => [['product_id' => $this->product->id, 'quantity' => '10', 'unit_price' => '10000']]]);
    $this->bill($this->vendor, ['date' => '2026-12-02', 'lines' => [['product_id' => $this->product->id, 'quantity' => '10', 'unit_price' => '12000']]]);

    expect($this->stock($this->product))->toBe(['qty' => '20.0000', 'value' => '220000.00', 'avg' => '11000.000000'])
        ->and($this->product->refresh()->last_purchase_price->toDecimalString())->toBe('12000.00');

    $invoice = $this->invoice($this->customer(), ['lines' => [['product_id' => $this->product->id, 'quantity' => '5', 'unit_price' => '15000']]]);

    expect($invoice->lines->first()->cogs_amount->toDecimalString())->toBe('55000.00')
        ->and($this->stock($this->product))->toBe(['qty' => '15.0000', 'value' => '165000.00', 'avg' => '11000.000000']);
});

it('memasukkan PPN ke harga pokok bila perusahaan belum PKP, dan tanpa PPN bila supplier bukan PKP', function () {
    $bill = $this->bill($this->vendor, [
        'vat_rate_id' => $this->taxRateId('PPN12'),
        'lines' => [['product_id' => $this->product->id, 'quantity' => '10', 'unit_price' => '10000']],
    ]);

    expect($bill->vat_capitalized)->toBeTrue()
        ->and($bill->payable->toDecimalString())->toBe('111000.00')
        ->and($this->journalRows($bill->journal))->toEqualCanonicalizing([
            ['1-1400', '111000.00', '0.00'],
            ['2-1100', '0.00', '111000.00'],
        ])
        ->and($this->stock($this->product)['avg'])->toBe('11100.000000')
        // Harga beli terakhir tetap sebelum PPN.
        ->and($this->product->refresh()->last_purchase_price->toDecimalString())->toBe('10000.00');

    $this->makePkp();
    $plain = $this->bill($this->supplier('SUP-02'), [
        'vat_rate_id' => $this->taxRateId('PPN12'),
        'lines' => [['product_id' => $this->product->id, 'quantity' => '1', 'unit_price' => '10000']],
    ]);

    expect($plain->vat->toDecimalString())->toBe('0.00')
        ->and($plain->vat_rate_id)->toBeNull()
        ->and($plain->vat_capitalized)->toBeFalse()
        ->and($this->journalRows($plain->journal))->toEqualCanonicalizing([
            ['1-1400', '10000.00', '0.00'],
            ['2-1100', '0.00', '10000.00'],
        ]);
});

it('membagi biaya tambahan sebanding DPP ke persediaan dan beban, dengan diskon dan akun beban kategori', function () {
    $this->makePkp();
    $category = app(SaveProductCategoryAction::class)->execute(['code' => 'ATK', 'name' => 'Alat tulis', 'expense_account_id' => $this->accountId('6-4000')]);
    $supplies = $this->stockProduct('ATK-01', ['type' => 'non_stock', 'category_id' => $category->id]);
    $other = $this->stockProduct('LAIN-01', ['type' => 'non_stock']);

    $bill = $this->bill($this->vendor, [
        'vat_rate_id' => $this->taxRateId('PPN12'),
        'additional_cost' => '10000',
        'lines' => [
            ['product_id' => $this->product->id, 'quantity' => '10', 'unit_price' => '10000', 'discount_percent' => '10'],
            ['product_id' => $supplies->id, 'quantity' => '2', 'unit_price' => '5000'],
            ['product_id' => $other->id, 'quantity' => '1', 'unit_price' => '3333'],
        ],
    ]);

    $lines = $bill->lines()->get();
    // DPP 90.000 / 10.000 / 3.333 → ongkir 8.709,71 / 967,75 / 322,55; kelebihan 0,01 dikurangi dari baris terbesar.
    expect($lines->map(fn ($line): string => $line->additional_cost->toDecimalString())->all())->toBe(['8709.70', '967.75', '322.55'])
        ->and($lines[0]->cost_amount->toDecimalString())->toBe('98709.70')
        ->and($bill->total->toDecimalString())->toBe($bill->dpp->plus($bill->vat)->plus('10000')->toDecimalString())
        ->and($this->stock($this->product)['value'])->toBe('98709.70')
        ->and($this->product->refresh()->last_purchase_price->toDecimalString())->toBe('9000.00')
        ->and($this->journalRows($bill->journal))->toEqualCanonicalizing([
            ['1-1400', '98709.70', '0.00'],
            ['6-4000', '10967.75', '0.00'],
            ['6-9000', '3655.55', '0.00'],
            ['1-1500', $bill->vat->toDecimalString(), '0.00'],
            ['2-1100', '0.00', $bill->payable->toDecimalString()],
        ])
        ->and($lines[1]->debit_account_id)->toBe($this->accountId('6-4000'));
});

it('memotong PPh 23 dari baris jasa: utang PPh dicatat dan utang ke supplier berkurang', function () {
    $this->makePkp();
    $service = $this->serviceProduct('JASA-01', ['is_vat_applicable' => true]);

    $bill = $this->bill($this->vendor, [
        'vat_rate_id' => $this->taxRateId('PPN12'),
        'withholding_rate_id' => $this->taxRateId('PPH23-2'),
        'lines' => [
            ['product_id' => $service->id, 'quantity' => '1', 'unit_price' => '1000000'],
            ['product_id' => $this->product->id, 'quantity' => '1', 'unit_price' => '500000'],
        ],
    ]);

    expect($bill->withholding_base->toDecimalString())->toBe('1000000.00')
        ->and($bill->withholding->toDecimalString())->toBe('20000.00')
        ->and($bill->total->toDecimalString())->toBe('1665000.00')
        ->and($bill->payable->toDecimalString())->toBe('1645000.00')
        ->and($bill->amount_due->toDecimalString())->toBe('1645000.00')
        ->and($this->journalRows($bill->journal))->toEqualCanonicalizing([
            ['6-9000', '1000000.00', '0.00'],
            ['1-1400', '500000.00', '0.00'],
            ['1-1500', '165000.00', '0.00'],
            ['2-1400', '0.00', '20000.00'],
            ['2-1100', '0.00', '1645000.00'],
        ])
        ->and($bill->taxes()->count())->toBe(2);
});

it('membukukan saldo awal utang ke ekuitas saldo awal tanpa baris', function () {
    $opening = app(PostPurchaseInvoiceAction::class)->execute($this->actor(), app(SavePurchaseInvoiceAction::class)->execute($this->actor(), [
        'kind' => 'opening',
        'date' => '2026-11-30',
        'due_date' => '2026-12-10',
        'branch_id' => $this->branchId(),
        'supplier_id' => $this->vendor->id,
        'reference' => 'LAMA-01',
        'opening_amount' => '2500000',
    ]));

    expect($opening->lines()->count())->toBe(0)
        ->and($opening->payable->toDecimalString())->toBe('2500000.00')
        ->and($opening->amount_due->toDecimalString())->toBe('2500000.00')
        ->and($opening->isOverdue())->toBeTrue()
        ->and($this->journalRows($opening->journal))->toEqualCanonicalizing([
            ['3-9000', '2500000.00', '0.00'],
            ['2-1100', '0.00', '2500000.00'],
        ]);
});

it('tidak menimpa harga beli terakhir dari faktur yang lebih baru dan memakai harga per satuan dasar', function () {
    $this->bill($this->vendor, ['date' => '2026-12-05', 'lines' => [['product_id' => $this->product->id, 'unit_id' => $this->unitId('BOX'), 'quantity' => '1', 'unit_price' => '95000']]]);
    expect($this->product->refresh()->last_purchase_price->toDecimalString())->toBe('9500.00')
        ->and($this->stock($this->product)['qty'])->toBe('10.0000');

    $this->bill($this->vendor, ['date' => '2026-12-01', 'lines' => [['product_id' => $this->product->id, 'quantity' => '10', 'unit_price' => '8000']]]);
    expect($this->product->refresh()->last_purchase_price->toDecimalString())->toBe('9500.00');
});

it('pembelian mundur menghitung ulang biaya rata-rata dan mengoreksi HPP penjualan sesudahnya', function () {
    $this->bill($this->vendor, ['date' => '2026-12-01', 'lines' => [['product_id' => $this->product->id, 'quantity' => '10', 'unit_price' => '10000']]]);
    $invoice = $this->invoice($this->customer(), ['date' => '2026-12-10', 'lines' => [['product_id' => $this->product->id, 'quantity' => '5', 'unit_price' => '15000']]]);
    expect($invoice->lines->first()->cogs_amount->toDecimalString())->toBe('50000.00');

    $this->bill($this->vendor, ['date' => '2026-12-05', 'lines' => [['product_id' => $this->product->id, 'quantity' => '10', 'unit_price' => '13000']]]);

    expect(InventoryRecalculation::query()->sole()->corrections_count)->toBe(1);

    $movement = StockMovement::query()->where('source_type', $invoice->getMorphClass())->where('source_id', $invoice->id)->sole();
    expect($movement->total_cost->toDecimalString())->toBe('57500.00')
        ->and($this->stock($this->product))->toBe(['qty' => '15.0000', 'value' => '172500.00', 'avg' => '11500.000000']);

    $correction = Journal::query()->where('reference', $invoice->number)->where('id', '!=', $invoice->journal_id)->sole();
    expect($this->journalRows($correction))->toEqualCanonicalizing([['5-1000', '7500.00', '0.00'], ['1-1400', '0.00', '7500.00']]);
});

it('menolak supplier tidak aktif, tanpa baris, dan biaya tambahan negatif', function () {
    $inactive = $this->supplier('SUP-09', ['is_active' => false]);

    expect(fn () => $this->draftBill($inactive, ['lines' => [['product_id' => $this->product->id, 'quantity' => '1', 'unit_price' => '1']]]))
        ->toThrow(PurchasingException::class, 'Supplier tidak ditemukan')
        ->and(fn () => $this->draftBill($this->vendor, ['lines' => []]))
        ->toThrow(PurchasingException::class, 'Isi minimal satu baris')
        ->and(fn () => $this->draftBill($this->vendor, ['additional_cost' => '-5', 'lines' => [['product_id' => $this->product->id, 'quantity' => '1', 'unit_price' => '1']]]))
        ->toThrow(PurchasingException::class);
});
