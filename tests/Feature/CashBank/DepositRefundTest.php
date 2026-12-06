<?php

declare(strict_types=1);

use App\Domain\CashBank\Actions\RefundDepositAction;
use App\Domain\CashBank\Enums\CashTransactionType;
use App\Domain\CashBank\Exceptions\CashBankException;
use App\Domain\CashBank\Models\CashIn;
use App\Domain\CashBank\Models\CashOut;
use App\Domain\Sales\Actions\SaveReceiptAction;
use App\Domain\Sales\Enums\SalesDocumentStatus;
use App\Domain\Tenancy\Models\Plan;
use Carbon\CarbonImmutable;

/*
 * D-085: pengembalian sisa uang muka pelanggan/supplier secara tunai (tertunda dari Fase 5–6).
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Jakarta'));
    $this->company = $this->createCompany();
    $this->company->subscriptions()->update(['plan_id' => Plan::query()->where('code', 'bisnis')->value('id')]);
    $this->owner = $this->ownerOf($this->company);
    $this->actingAs($this->owner);
    $this->inCompany($this->company);
    $this->refund = fn (object $source, string $amount, string $date = '2026-12-12', string $account = '1-1101') => app(RefundDepositAction::class)
        ->execute($this->owner, $source, ['date' => $date, 'cash_bank_account_id' => $this->cashBankId($account), 'amount' => $amount, 'notes' => 'Dikembalikan']);
});

it('mengembalikan uang muka pelanggan dari penerimaan sebagai kas keluar', function () {
    $buyer = $this->customer();
    $receipt = $this->receive($buyer, '2026-12-10', '80000', []);
    expect($receipt->deposit_remaining->toDecimalString())->toBe('80000.00');

    $refund = ($this->refund)($receipt, '30000');

    expect($refund)->toBeInstanceOf(CashOut::class)
        ->and($refund->type)->toBe(CashTransactionType::Out)
        ->and($refund->status)->toBe(SalesDocumentStatus::Posted)
        ->and($refund->number)->toBe('CO/PST/2026/12/00001')
        ->and($refund->customer_id)->toBe($buyer->id)
        ->and($refund->reference)->toBe($receipt->number)
        ->and($refund->source->is($receipt))->toBeTrue()
        ->and($this->journalRows($refund->journal))->toEqualCanonicalizing([
            ['2-1700', '30000.00', '0.00'],
            ['1-1101', '0.00', '30000.00'],
        ])
        ->and($receipt->fresh()->deposit_remaining->toDecimalString())->toBe('50000.00');

    $depositLine = $refund->journal->lines()->where('debit', '>', 0)->sole();
    expect($depositLine->partner_id)->toBe($buyer->id);

    expect(fn () => ($this->refund)($receipt, '50000.01'))->toThrow(CashBankException::class, 'tidak melebihi sisa uang muka')
        ->and(fn () => ($this->refund)($receipt, '1000', '2026-12-09'))->toThrow(CashBankException::class, 'tidak boleh sebelum');

    ($this->refund)($receipt, '50000');
    expect($receipt->fresh()->deposit_remaining->toDecimalString())->toBe('0.00')
        ->and(fn () => ($this->refund)($receipt, '1'))->toThrow(CashBankException::class, 'Tidak ada sisa uang muka');
});

it('mengembalikan uang muka dari retur penjualan atas faktur lunas', function () {
    $product = $this->stockProduct();
    $this->stockIn($product, '2026-12-01', '10', '10000');
    $buyer = $this->customer();
    $invoice = $this->invoice($buyer, ['lines' => [['product_id' => $product->id, 'quantity' => '4', 'unit_price' => '15000']]]);
    $this->receive($buyer, '2026-12-10', '60000', [[$invoice, '60000']]);
    $return = $this->salesReturn($invoice, '2026-12-11', [$invoice->lines->first()->id => '1']);

    expect($return->deposit_remaining->toDecimalString())->toBe('15000.00');

    $refund = ($this->refund)($return, '15000');

    expect($refund->customer_id)->toBe($buyer->id)
        ->and($this->journalRows($refund->journal))->toEqualCanonicalizing([
            ['2-1700', '15000.00', '0.00'],
            ['1-1101', '0.00', '15000.00'],
        ])
        ->and($return->fresh()->deposit_remaining->toDecimalString())->toBe('0.00');
});

it('menerima kembali uang muka pembelian sebagai kas masuk', function () {
    $vendor = $this->supplier();
    $payment = $this->pay($vendor, '2026-12-10', '100000', []);

    $refund = ($this->refund)($payment, '40000', '2026-12-12', '1-1201');

    expect($refund)->toBeInstanceOf(CashIn::class)
        ->and($refund->number)->toBe('CI/PST/2026/12/00001')
        ->and($refund->supplier_id)->toBe($vendor->id)
        ->and($this->journalRows($refund->journal))->toEqualCanonicalizing([
            ['1-1201', '40000.00', '0.00'],
            ['1-1600', '0.00', '40000.00'],
        ])
        ->and($payment->fresh()->deposit_remaining->toDecimalString())->toBe('60000.00');

    $depositLine = $refund->journal->lines()->where('credit', '>', 0)->sole();
    expect($depositLine->partner_id)->toBe($vendor->id)
        ->and($depositLine->partner_type)->toBe($vendor->getMorphClass());
});

it('menerima kembali uang muka dari retur pembelian atas faktur lunas', function () {
    $product = $this->stockProduct();
    $vendor = $this->supplier();
    $bill = $this->bill($vendor, ['lines' => [['product_id' => $product->id, 'quantity' => '10', 'unit_price' => '10000']]]);
    $this->pay($vendor, '2026-12-05', '100000', [[$bill, '100000']]);
    $return = $this->purchaseReturn($bill, '2026-12-06', [$bill->lines->first()->id => '2']);

    expect($return->deposit_remaining->toDecimalString())->toBe('20000.00');

    $refund = ($this->refund)($return, '20000');

    expect($this->journalRows($refund->journal))->toEqualCanonicalizing([
        ['1-1101', '20000.00', '0.00'],
        ['1-1600', '0.00', '20000.00'],
    ])->and($return->fresh()->deposit_remaining->toDecimalString())->toBe('0.00');
});

it('menolak pengembalian dari dokumen draft atau rekening cabang lain', function () {
    $buyer = $this->customer();
    $draft = app(SaveReceiptAction::class)->execute($this->owner, [
        'date' => '2026-12-10', 'branch_id' => $this->branchId(), 'customer_id' => $buyer->id,
        'cash_bank_account_id' => $this->cashBankId(), 'amount' => '50000', 'allocations' => [],
    ]);

    expect(fn () => ($this->refund)($draft, '1000'))->toThrow(CashBankException::class, 'Tidak ada sisa uang muka');

    $this->bandungBranch();
    $receipt = $this->receive($buyer, '2026-12-10', '50000', []);

    expect(fn () => ($this->refund)($receipt, '1000', '2026-12-12', '1-1103'))->toThrow(CashBankException::class, 'Rekening kas/bank tidak valid');
});
