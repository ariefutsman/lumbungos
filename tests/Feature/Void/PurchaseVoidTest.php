<?php

declare(strict_types=1);

use App\Domain\Accounting\Services\LedgerService;
use App\Domain\Inventory\Exceptions\InventoryException;
use App\Domain\Purchasing\Actions\ApplySupplierDepositAction;
use App\Domain\Purchasing\Actions\VoidPurchaseDocumentAction;
use App\Domain\Sales\Actions\VoidDepositAllocationAction;
use App\Domain\Sales\Enums\SalesDocumentStatus;
use App\Domain\Shared\Exceptions\VoidException;
use Carbon\CarbonImmutable;

/*
 * PRD 8: void dokumen pembelian (faktur, retur, pembayaran) dengan urutan wajib (D-088).
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Jakarta'));
    $this->company = $this->createCompany();
    $this->owner = $this->ownerOf($this->company);
    $this->actingAs($this->owner);
    $this->inCompany($this->company);
    $this->void = fn (object $document) => app(VoidPurchaseDocumentAction::class)->execute($this->owner, $document, 'Salah input');
    $this->balances = fn (): array => collect(app(LedgerService::class)->trialBalance(CarbonImmutable::parse('2026-12-31'))->rows)
        ->mapWithKeys(fn ($row): array => [$row->account->code => $row->balance->toDecimalString()])
        ->all();
});

it('void faktur pembelian mengeluarkan kembali barangnya dan membalik jurnal', function () {
    $product = $this->stockProduct();
    $vendor = $this->supplier();
    $bill = $this->bill($vendor, ['lines' => [['product_id' => $product->id, 'quantity' => '10', 'unit_price' => '10000']]]);
    expect($this->stock($product)['qty'])->toBe('10.0000');

    ($this->void)($bill);

    expect($bill->fresh()->status)->toBe(SalesDocumentStatus::Void)
        ->and($this->stock($product))->toBe(['qty' => '0.0000', 'value' => '0.00', 'avg' => '10000.000000'])
        ->and(($this->balances)())->toBe([]);
});

it('menolak void faktur pembelian yang barangnya sudah terjual', function () {
    $product = $this->stockProduct();
    $bill = $this->bill($this->supplier(), ['lines' => [['product_id' => $product->id, 'quantity' => '10', 'unit_price' => '10000']]]);
    $this->stockOut($product, '2026-12-11', '3');

    expect(fn () => ($this->void)($bill))->toThrow(InventoryException::class, 'minus')
        ->and($bill->fresh()->status)->toBe(SalesDocumentStatus::Posted);
});

it('mengikuti urutan pembayaran → retur → faktur, dan alokasi uang muka supplier', function () {
    $product = $this->stockProduct();
    $vendor = $this->supplier();
    $bill = $this->bill($vendor, ['lines' => [['product_id' => $product->id, 'quantity' => '10', 'unit_price' => '10000']]]);
    $payment = $this->pay($vendor, '2026-12-11', '100000', [[$bill, '100000']]);
    $return = $this->purchaseReturn($bill, '2026-12-12', [$bill->lines->first()->id => '2']);
    expect($return->deposit_remaining->toDecimalString())->toBe('20000.00');

    $other = $this->bill($vendor, ['date' => '2026-12-12', 'lines' => [['product_id' => $this->serviceProduct()->id, 'quantity' => '1', 'unit_price' => '15000']]]);
    $allocation = app(ApplySupplierDepositAction::class)->execute($this->owner, $return, ['date' => '2026-12-13', 'purchase_invoice_id' => $other->id, 'amount' => '15000']);

    expect(fn () => ($this->void)($bill))->toThrow(VoidException::class, $payment->number)
        ->and(fn () => ($this->void)($return))->toThrow(VoidException::class, 'sudah dialokasikan')
        ->and(fn () => ($this->void)($other))->toThrow(VoidException::class, $return->number);

    app(VoidDepositAllocationAction::class)->execute($this->owner, $allocation, 'Salah faktur');
    expect($return->fresh()->deposit_remaining->toDecimalString())->toBe('20000.00')
        ->and($other->fresh()->amount_due->toDecimalString())->toBe('15000.00');

    ($this->void)($return);
    expect($this->stock($product)['qty'])->toBe('10.0000');

    ($this->void)($payment);
    expect($bill->fresh()->amount_due->toDecimalString())->toBe('100000.00');

    ($this->void)($bill);
    ($this->void)($other);
    expect(($this->balances)())->toBe([])
        ->and($this->stock($product)['qty'])->toBe('0.0000');
});
