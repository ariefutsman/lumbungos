<?php

declare(strict_types=1);

use App\Domain\Purchasing\Models\PurchaseInvoice;
use App\Domain\Purchasing\Models\PurchaseReturn;
use App\Domain\Purchasing\Models\SupplierPayment;
use App\Domain\Sales\Enums\PaymentStatus;
use App\Domain\Sales\Enums\SalesDocumentStatus;
use App\Domain\Sales\Models\Payment;
use App\Filament\Resources\OpeningPayables\Pages\CreateOpeningPayable;
use App\Filament\Resources\PurchaseInvoices\Pages\CreatePurchaseInvoice;
use App\Filament\Resources\PurchaseInvoices\Pages\EditPurchaseInvoice;
use App\Filament\Resources\PurchaseInvoices\Pages\ViewPurchaseInvoice;
use App\Filament\Resources\PurchaseReturns\Pages\CreatePurchaseReturn;
use App\Filament\Resources\PurchaseReturns\Pages\ViewPurchaseReturn;
use App\Filament\Resources\SupplierPayments\Pages\CreateSupplierPayment;
use App\Filament\Resources\SupplierPayments\Pages\ViewSupplierPayment;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Repeater;
use Livewire\Livewire;

/*
 * Alur UI Filament Fase 6: semua aksi lewat action domain.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Jakarta'));
    $this->company = $this->createCompany();
    $this->owner = $this->ownerOf($this->company);
    $this->actingInCompany($this->owner, $this->company);
    $this->inCompany($this->company);
    $this->product = $this->stockProduct('BRG-01', ['last_purchase_price' => '9500']);
    $this->vendor = $this->supplier('SUP-01', ['payment_term_days' => 14]);
    $this->undoRepeaterFake = Repeater::fake();
});

afterEach(function () {
    ($this->undoRepeaterFake)();
});

function billForm(array $overrides = []): array
{
    return [
        'kind' => 'credit',
        'date' => '2026-12-10',
        'supplier_id' => test()->vendor->id,
        'warehouse_id' => test()->warehouseId(),
        'reference' => 'SUP-001',
        'lines' => [['product_id' => test()->product->id, 'unit_id' => test()->unitId('PCS'), 'quantity' => '10', 'unit_price' => '10000', 'discount_percent' => null, 'discount' => null, 'notes' => null]],
        ...$overrides,
    ];
}

it('membuat, mengubah, dan memposting faktur pembelian lewat form', function () {
    Livewire::test(CreatePurchaseInvoice::class)
        ->fillForm(billForm(['additional_cost' => '5000']))
        ->assertSee('Rp 105.000')
        ->call('create')
        ->assertHasNoFormErrors();

    $draft = PurchaseInvoice::query()->sole();
    expect($draft->status)->toBe(SalesDocumentStatus::Draft)
        ->and($draft->due_date->toDateString())->toBe('2026-12-24')
        ->and($draft->payable->toDecimalString())->toBe('105000.00');

    Livewire::test(EditPurchaseInvoice::class, ['record' => $draft->getRouteKey()])
        ->assertFormSet(['payment_term_days' => 14, 'additional_cost' => '5000.00', 'reference' => 'SUP-001'])
        ->fillForm(billForm(['additional_cost' => '6000']))
        ->call('save')
        ->assertHasNoFormErrors();

    expect($draft->fresh()->total->toDecimalString())->toBe('106000.00');

    Livewire::test(ViewPurchaseInvoice::class, ['record' => $draft->getRouteKey()])
        ->callAction('post')
        ->assertNotified('Dokumen BILL/PST/2026/12/00001 diposting.');

    $bill = $draft->fresh();
    expect($bill->status)->toBe(SalesDocumentStatus::Posted)
        ->and($this->stock($this->product))->toBe(['qty' => '10.0000', 'value' => '106000.00', 'avg' => '10600.000000']);

    Livewire::test(ViewPurchaseInvoice::class, ['record' => $bill->getRouteKey()])
        ->assertActionHidden('edit')
        ->assertActionVisible('pay')
        ->assertActionVisible('return');
});

it('mengisi harga bawaan dari harga beli terakhir × rasio satuan', function () {
    Livewire::test(CreatePurchaseInvoice::class)
        ->fillForm(['supplier_id' => $this->vendor->id])
        ->set('data.lines', [['product_id' => null, 'unit_id' => null, 'quantity' => '1', 'unit_price' => null, 'discount_percent' => null, 'discount' => null, 'notes' => null]])
        ->set('data.lines.0.product_id', $this->product->id)
        ->assertSet('data.lines.0.unit_price', '9500.00')
        ->set('data.lines.0.unit_id', $this->unitId('BOX'))
        ->assertSet('data.lines.0.unit_price', '95000.00');
});

it('membayar dari tombol faktur, lalu kelebihan dialokasikan ke faktur lain', function () {
    $service = $this->serviceProduct();
    $first = $this->bill($this->vendor, ['lines' => [['product_id' => $service->id, 'quantity' => '1', 'unit_price' => '50000']]]);

    Livewire::test(CreateSupplierPayment::class, ['invoice' => (string) $first->id])
        ->assertFormSet(['supplier_id' => $this->vendor->id, 'amount' => '50000.00'])
        ->fillForm(['cash_bank_account_id' => $this->cashBankId(), 'amount' => '80000'])
        ->call('create')
        ->assertHasNoFormErrors();

    $payment = SupplierPayment::query()->sole();
    Livewire::test(ViewSupplierPayment::class, ['record' => $payment->getRouteKey()])
        ->callAction('post')
        ->assertNotified('Dokumen PAY/PST/2026/12/00001 diposting.');

    expect($first->fresh()->payment_status)->toBe(PaymentStatus::Paid)
        ->and($payment->fresh()->deposit_remaining->toDecimalString())->toBe('30000.00')
        ->and(Payment::query()->receipts()->count())->toBe(0);

    $second = $this->bill($this->vendor, ['lines' => [['product_id' => $service->id, 'quantity' => '1', 'unit_price' => '20000']]]);

    Livewire::test(ViewSupplierPayment::class, ['record' => $payment->getRouteKey()])
        ->assertActionVisible('applySupplierDeposit')
        ->callAction('applySupplierDeposit', ['date' => '2026-12-15', 'purchase_invoice_id' => $second->id, 'amount' => '20000'])
        ->assertHasNoActionErrors()
        ->assertNotified('Uang muka dialokasikan ke BILL/PST/2026/12/00002.');

    expect($second->fresh()->payment_status)->toBe(PaymentStatus::Paid)
        ->and($payment->fresh()->deposit_remaining->toDecimalString())->toBe('10000.00');
});

it('mengisi faktur terbuka otomatis di form pembayaran supplier', function () {
    $service = $this->serviceProduct();
    $this->bill($this->vendor, ['lines' => [['product_id' => $service->id, 'quantity' => '1', 'unit_price' => '30000']]]);
    $this->bill($this->vendor, ['lines' => [['product_id' => $service->id, 'quantity' => '1', 'unit_price' => '20000']]]);

    Livewire::test(CreateSupplierPayment::class)
        ->fillForm(['supplier_id' => $this->vendor->id, 'cash_bank_account_id' => $this->cashBankId(), 'amount' => '50000'])
        ->callAction(TestAction::make('fillOpen')->schemaComponent('allocationsSection', schema: 'form'))
        ->assertNotified('2 faktur terbuka diisi.')
        ->call('create')
        ->assertHasNoFormErrors();

    expect(SupplierPayment::query()->sole()->allocations()->count())->toBe(2);
});

it('membuat retur pembelian dari faktur asal dan menolak qty melebihi sisa', function () {
    $bill = $this->bill($this->vendor, ['lines' => [['product_id' => $this->product->id, 'quantity' => '4', 'unit_price' => '10000']]]);
    $lineId = $bill->lines->first()->id;

    Livewire::test(CreatePurchaseReturn::class, ['invoice' => (string) $bill->id])
        ->assertFormSet(['purchase_invoice_id' => $bill->id])
        ->fillForm(['date' => '2026-12-12', 'lines' => [['purchase_invoice_line_id' => $lineId, 'quantity' => '5', 'notes' => null]]])
        ->call('create')
        ->assertNotified();

    expect(PurchaseReturn::query()->count())->toBe(0);

    Livewire::test(CreatePurchaseReturn::class, ['invoice' => (string) $bill->id])
        ->fillForm(['date' => '2026-12-12', 'lines' => [['purchase_invoice_line_id' => $lineId, 'quantity' => '1', 'notes' => 'Cacat']]])
        ->call('create')
        ->assertHasNoFormErrors();

    $return = PurchaseReturn::query()->sole();
    Livewire::test(ViewPurchaseReturn::class, ['record' => $return->getRouteKey()])
        ->callAction('post')
        ->assertNotified('Dokumen PR/PST/2026/12/00001 diposting.');

    expect($bill->fresh()->amount_due->toDecimalString())->toBe('30000.00')
        ->and($this->stock($this->product)['qty'])->toBe('3.0000');
});

it('membuat saldo awal utang lewat form', function () {
    Livewire::test(CreateOpeningPayable::class)
        ->fillForm(['date' => '2026-12-01', 'supplier_id' => $this->vendor->id, 'branch_id' => $this->branchId(), 'reference' => 'SUP-LAMA-7', 'opening_amount' => '750000'])
        ->call('create')
        ->assertHasNoFormErrors();

    $opening = PurchaseInvoice::query()->sole();
    expect($opening->kind->value)->toBe('opening')
        ->and($opening->payable->toDecimalString())->toBe('750000.00')
        ->and($opening->due_date->toDateString())->toBe('2026-12-15');
});
