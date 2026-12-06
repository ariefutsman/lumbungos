<?php

declare(strict_types=1);

use App\Domain\Sales\Enums\PaymentStatus;
use App\Domain\Sales\Enums\SalesDocumentStatus;
use App\Domain\Sales\Models\Payment;
use App\Domain\Sales\Models\SalesInvoice;
use App\Domain\Sales\Models\SalesReturn;
use App\Domain\Sales\Services\SalesSettingsService;
use App\Filament\Pages\Sales\SalesSettings;
use App\Filament\Resources\OpeningReceivables\Pages\CreateOpeningReceivable;
use App\Filament\Resources\Receipts\Pages\CreateReceipt;
use App\Filament\Resources\Receipts\Pages\ViewReceipt;
use App\Filament\Resources\SalesInvoices\Pages\CreateSalesInvoice;
use App\Filament\Resources\SalesInvoices\Pages\EditSalesInvoice;
use App\Filament\Resources\SalesInvoices\Pages\ViewSalesInvoice;
use App\Filament\Resources\SalesReturns\Pages\CreateSalesReturn;
use App\Filament\Resources\SalesReturns\Pages\ViewSalesReturn;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Repeater;
use Livewire\Livewire;

/*
 * Alur UI Filament Fase 5: semua aksi lewat action domain.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Jakarta'));
    $this->company = $this->createCompany();
    $this->owner = $this->ownerOf($this->company);
    $this->actingInCompany($this->owner, $this->company);
    $this->inCompany($this->company);
    $this->product = $this->stockProduct('BRG-01', ['sale_price' => '15000']);
    $this->buyer = $this->customer('PLG-01', ['credit_limit' => '100000']);
    $this->undoRepeaterFake = Repeater::fake();
});

afterEach(function () {
    ($this->undoRepeaterFake)();
});

function invoiceForm(array $overrides = []): array
{
    return [
        'kind' => 'credit',
        'date' => '2026-12-10',
        'customer_id' => test()->buyer->id,
        'warehouse_id' => test()->warehouseId(),
        'payment_term_days' => '14',
        'lines' => [['product_id' => test()->product->id, 'unit_id' => test()->unitId('PCS'), 'quantity' => '4', 'unit_price' => '15000', 'discount_percent' => null, 'discount' => null, 'notes' => null]],
        ...$overrides,
    ];
}

it('membuat, mengubah, memposting, dan mencetak faktur lewat form', function () {
    $this->stockIn($this->product, '2026-12-01', '10', '10000');

    Livewire::test(CreateSalesInvoice::class)
        ->fillForm(invoiceForm())
        ->assertSee('Rp 60.000')
        ->call('create')
        ->assertHasNoFormErrors();

    $draft = SalesInvoice::query()->sole();
    expect($draft->status)->toBe(SalesDocumentStatus::Draft)
        ->and($draft->due_date->toDateString())->toBe('2026-12-24');

    Livewire::test(EditSalesInvoice::class, ['record' => $draft->getRouteKey()])
        ->assertFormSet(['payment_term_days' => 14])
        ->fillForm(invoiceForm(['lines' => [['product_id' => $this->product->id, 'unit_id' => $this->unitId('PCS'), 'quantity' => '8', 'unit_price' => '15000', 'discount_percent' => '10', 'discount' => null, 'notes' => null]]]))
        ->call('save')
        ->assertHasNoFormErrors();

    expect($draft->fresh()->total->toDecimalString())->toBe('108000.00');

    // Melebihi batas kredit 100.000: peringatan saja (bawaan), posting tetap berhasil.
    Livewire::test(ViewSalesInvoice::class, ['record' => $draft->getRouteKey()])
        ->mountAction('post')
        ->assertMountedActionModalSee('melebihi batas kredit')
        ->callMountedAction()
        ->assertNotified('Dokumen INV/PST/2026/12/00001 diposting.');

    $invoice = $draft->fresh();
    expect($invoice->status)->toBe(SalesDocumentStatus::Posted)
        ->and($this->stock($this->product)['qty'])->toBe('2.0000');

    Livewire::test(ViewSalesInvoice::class, ['record' => $invoice->getRouteKey()])
        ->assertActionVisible('pdf')
        ->assertActionHidden('edit')
        ->callAction('pdf')
        ->assertFileDownloaded('invpst20261200001.pdf');
});

it('memblokir posting di atas batas kredit bila pengaturan aktif', function () {
    Livewire::test(SalesSettings::class)
        ->fillForm(['block_over_credit_limit' => true])
        ->call('save')
        ->assertNotified('Pengaturan penjualan tersimpan.');

    expect(app(SalesSettingsService::class)->blocksOverCreditLimit())->toBeTrue();

    $this->stockIn($this->product, '2026-12-01', '10', '10000');
    $draft = $this->draftInvoice($this->buyer, ['lines' => [['product_id' => $this->product->id, 'quantity' => '10', 'unit_price' => '15000']]]);

    Livewire::test(ViewSalesInvoice::class, ['record' => $draft->getRouteKey()])
        ->callAction('post')
        ->assertNotified();

    expect($draft->fresh()->status)->toBe(SalesDocumentStatus::Draft);
});

it('menerima pembayaran dari tombol faktur, lalu kelebihan dialokasikan ke faktur lain', function () {
    $service = $this->serviceProduct();
    $first = $this->invoice($this->buyer, ['lines' => [['product_id' => $service->id, 'quantity' => '1', 'unit_price' => '50000']]]);

    Livewire::test(CreateReceipt::class, ['invoice' => (string) $first->id])
        ->assertFormSet(['customer_id' => $this->buyer->id, 'amount' => '50000.00'])
        ->fillForm(['cash_bank_account_id' => $this->cashBankId(), 'amount' => '80000'])
        ->call('create')
        ->assertHasNoFormErrors();

    $receipt = Payment::query()->sole();
    Livewire::test(ViewReceipt::class, ['record' => $receipt->getRouteKey()])
        ->callAction('post')
        ->assertNotified('Dokumen RCV/PST/2026/12/00001 diposting.');

    expect($first->fresh()->payment_status)->toBe(PaymentStatus::Paid)
        ->and($receipt->fresh()->deposit_remaining->toDecimalString())->toBe('30000.00');

    $second = $this->invoice($this->buyer, ['lines' => [['product_id' => $service->id, 'quantity' => '1', 'unit_price' => '20000']]]);

    Livewire::test(ViewReceipt::class, ['record' => $receipt->getRouteKey()])
        ->assertActionVisible('applyDeposit')
        ->callAction('applyDeposit', ['date' => '2026-12-14', 'sales_invoice_id' => $second->id, 'amount' => '20000'])
        ->assertNotified('Tanggal alokasi tidak boleh sebelum tanggal RCV/PST/2026/12/00001 (15/12/2026).');

    Livewire::test(ViewReceipt::class, ['record' => $receipt->getRouteKey()])
        ->callAction('applyDeposit', ['date' => '2026-12-15', 'sales_invoice_id' => $second->id, 'amount' => '20000'])
        ->assertHasNoActionErrors()
        ->assertActionNotMounted()
        ->assertNotified('Uang muka dialokasikan ke INV/PST/2026/12/00002.');

    expect($second->fresh()->payment_status)->toBe(PaymentStatus::Paid)
        ->and($receipt->fresh()->deposit_remaining->toDecimalString())->toBe('10000.00');
});

it('mengisi faktur terbuka otomatis di form penerimaan', function () {
    $service = $this->serviceProduct();
    $this->invoice($this->buyer, ['lines' => [['product_id' => $service->id, 'quantity' => '1', 'unit_price' => '30000']]]);
    $this->invoice($this->buyer, ['lines' => [['product_id' => $service->id, 'quantity' => '1', 'unit_price' => '20000']]]);

    Livewire::test(CreateReceipt::class)
        ->fillForm(['customer_id' => $this->buyer->id, 'cash_bank_account_id' => $this->cashBankId(), 'amount' => '50000'])
        ->callAction(TestAction::make('fillOpen')->schemaComponent('allocationsSection', schema: 'form'))
        ->assertNotified('2 faktur terbuka diisi.')
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Payment::query()->sole()->allocations()->count())->toBe(2);
});

it('membuat retur dari faktur asal dan menolak qty melebihi sisa', function () {
    $this->stockIn($this->product, '2026-12-01', '10', '10000');
    $invoice = $this->invoice($this->buyer, ['lines' => [['product_id' => $this->product->id, 'quantity' => '4', 'unit_price' => '15000']]]);
    $lineId = $invoice->lines->first()->id;

    Livewire::test(CreateSalesReturn::class, ['invoice' => (string) $invoice->id])
        ->assertFormSet(['sales_invoice_id' => $invoice->id])
        ->fillForm(['date' => '2026-12-12', 'lines' => [['sales_invoice_line_id' => $lineId, 'quantity' => '5', 'notes' => null]]])
        ->call('create')
        ->assertNotified();

    expect(SalesReturn::query()->count())->toBe(0);

    Livewire::test(CreateSalesReturn::class, ['invoice' => (string) $invoice->id])
        ->fillForm(['date' => '2026-12-12', 'lines' => [['sales_invoice_line_id' => $lineId, 'quantity' => '1', 'notes' => 'Rusak']]])
        ->call('create')
        ->assertHasNoFormErrors();

    $return = SalesReturn::query()->sole();
    Livewire::test(ViewSalesReturn::class, ['record' => $return->getRouteKey()])
        ->callAction('post')
        ->assertNotified('Dokumen SR/PST/2026/12/00001 diposting.');

    expect($invoice->fresh()->amount_due->toDecimalString())->toBe('45000.00')
        ->and($this->stock($this->product)['qty'])->toBe('7.0000');
});

it('membuat saldo awal piutang lewat form', function () {
    Livewire::test(CreateOpeningReceivable::class)
        ->fillForm(['date' => '2026-12-01', 'customer_id' => $this->buyer->id, 'branch_id' => $this->branchId(), 'reference' => 'INV-LAMA-7', 'opening_amount' => '750000'])
        ->call('create')
        ->assertHasNoFormErrors();

    $opening = SalesInvoice::query()->sole();
    expect($opening->kind->value)->toBe('opening')
        ->and($opening->total->toDecimalString())->toBe('750000.00')
        ->and($opening->due_date->toDateString())->toBe('2026-12-31');
});
