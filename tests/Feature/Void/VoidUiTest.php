<?php

declare(strict_types=1);

use App\Domain\CashBank\Enums\CashTransactionType;
use App\Domain\Inventory\Enums\StockDocumentStatus;
use App\Domain\Sales\Actions\ApplyCustomerDepositAction;
use App\Domain\Sales\Enums\SalesDocumentStatus;
use App\Domain\Tenancy\Enums\CompanyRole;
use App\Filament\Resources\CashOuts\Pages\ViewCashOut;
use App\Filament\Resources\PurchaseInvoices\Pages\ViewPurchaseInvoice;
use App\Filament\Resources\Receipts\Pages\ViewReceipt;
use App\Filament\Resources\SalesInvoices\Pages\ViewSalesInvoice;
use App\Filament\Resources\StockAdjustments\Pages\ViewStockAdjustment;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

/*
 * Tombol Void di halaman dokumen (PRD 8): alasan wajib, hanya Owner & Akuntan, pesan aturan berbahasa Indonesia.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Jakarta'));
    $this->company = $this->createCompany();
    $this->owner = $this->ownerOf($this->company);
    $this->actingInCompany($this->owner, $this->company);
    $this->inCompany($this->company);
});

it('mem-void faktur penjualan lewat tombol dan menampilkan info void', function () {
    $buyer = $this->customer();
    $invoice = $this->invoice($buyer, ['lines' => [['product_id' => $this->serviceProduct()->id, 'quantity' => '1', 'unit_price' => '50000']]]);
    $receipt = $this->receive($buyer, '2026-12-11', '50000', [[$invoice, '50000']]);

    Livewire::test(ViewSalesInvoice::class, ['record' => $invoice->getRouteKey()])
        ->assertActionVisible('void')
        ->callAction('void', ['reason' => ''])
        ->assertHasActionErrors(['reason' => 'required']);

    Livewire::test(ViewSalesInvoice::class, ['record' => $invoice->getRouteKey()])
        ->callAction('void', ['reason' => 'Salah pelanggan'])
        ->assertNotified('Faktur sudah dilunasi sebagian/seluruhnya lewat '.$receipt->number.'. Void pembayaran atau alokasi uang muka itu terlebih dahulu.');

    Livewire::test(ViewReceipt::class, ['record' => $receipt->getRouteKey()])
        ->callAction('void', ['reason' => 'Salah pelanggan'])
        ->assertNotified('Dokumen '.$receipt->number.' di-void.');

    Livewire::test(ViewSalesInvoice::class, ['record' => $invoice->getRouteKey()])
        ->callAction('void', ['reason' => 'Salah pelanggan'])
        ->assertNotified('Dokumen '.$invoice->number.' di-void.')
        ->assertActionHidden('void')
        ->assertActionHidden('pdf');

    Livewire::test(ViewSalesInvoice::class, ['record' => $invoice->getRouteKey()])
        ->assertSee('Salah pelanggan')
        ->assertSee('Di-void oleh');

    expect($invoice->fresh()->status)->toBe(SalesDocumentStatus::Void);
});

it('menyembunyikan tombol void untuk Admin', function () {
    $invoice = $this->invoice($this->customer(), ['lines' => [['product_id' => $this->serviceProduct()->id, 'quantity' => '1', 'unit_price' => '50000']]]);
    $admin = $this->addMember($this->company, CompanyRole::Admin);
    $this->actingInCompany($admin, $this->company);

    Livewire::test(ViewSalesInvoice::class, ['record' => $invoice->getRouteKey()])
        ->assertActionHidden('void');
});

it('mem-void dokumen pembelian, kas, dan stok lewat tombol', function () {
    $product = $this->stockProduct();
    $adjustment = $this->stockIn($product, '2026-12-01', '5', '1000');
    $bill = $this->bill($this->supplier(), ['lines' => [['product_id' => $this->serviceProduct()->id, 'quantity' => '1', 'unit_price' => '20000']]]);
    $cash = $this->postCash($this->draftCash(CashTransactionType::Out, [['account' => '6-3000', 'amount' => '10000']]));

    Livewire::test(ViewPurchaseInvoice::class, ['record' => $bill->getRouteKey()])
        ->callAction('void', ['reason' => 'Batal'])
        ->assertNotified('Dokumen '.$bill->number.' di-void.');
    Livewire::test(ViewCashOut::class, ['record' => $cash->getRouteKey()])
        ->callAction('void', ['reason' => 'Batal'])
        ->assertNotified('Dokumen '.$cash->number.' di-void.');
    Livewire::test(ViewStockAdjustment::class, ['record' => $adjustment->getRouteKey()])
        ->callAction('void', ['reason' => 'Batal'])
        ->assertNotified('Dokumen '.$adjustment->number.' di-void.');

    expect($bill->fresh()->status)->toBe(SalesDocumentStatus::Void)
        ->and($cash->fresh()->status)->toBe(SalesDocumentStatus::Void)
        ->and($adjustment->fresh()->status)->toBe(StockDocumentStatus::Void);
});

it('mem-void alokasi uang muka dari halaman penerimaan', function () {
    $buyer = $this->customer();
    $receipt = $this->receive($buyer, '2026-12-10', '50000', []);
    $invoice = $this->invoice($buyer, ['date' => '2026-12-11', 'lines' => [['product_id' => $this->serviceProduct()->id, 'quantity' => '1', 'unit_price' => '30000']]]);
    $allocation = app(ApplyCustomerDepositAction::class)->execute($this->owner, $receipt, ['date' => '2026-12-12', 'sales_invoice_id' => $invoice->id, 'amount' => '30000']);

    Livewire::test(ViewReceipt::class, ['record' => $receipt->getRouteKey()])
        ->assertActionVisible('voidDeposit')
        ->callAction('voidDeposit', ['allocation_id' => $allocation->id, 'reason' => 'Salah faktur'])
        ->assertNotified('Alokasi uang muka ke '.$invoice->number.' di-void.');

    expect($receipt->fresh()->deposit_remaining->toDecimalString())->toBe('50000.00');

    Livewire::test(ViewReceipt::class, ['record' => $receipt->getRouteKey()])
        ->assertActionHidden('voidDeposit');
});
