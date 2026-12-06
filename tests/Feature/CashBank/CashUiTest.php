<?php

declare(strict_types=1);

use App\Domain\CashBank\Models\CashIn;
use App\Domain\CashBank\Models\CashOut;
use App\Domain\CashBank\Models\CashTransfer;
use App\Domain\Sales\Enums\SalesDocumentStatus;
use App\Filament\Pages\CashBank\CashBalances;
use App\Filament\Pages\Reports\GeneralLedger;
use App\Filament\Resources\CashIns\Pages\CreateCashIn;
use App\Filament\Resources\CashIns\Pages\ViewCashIn;
use App\Filament\Resources\CashOuts\Pages\CreateCashOut;
use App\Filament\Resources\CashOuts\Pages\EditCashOut;
use App\Filament\Resources\CashOuts\Pages\ViewCashOut;
use App\Filament\Resources\CashTransfers\Pages\CreateCashTransfer;
use App\Filament\Resources\CashTransfers\Pages\ViewCashTransfer;
use App\Filament\Resources\Receipts\Pages\ViewReceipt;
use App\Filament\Resources\SupplierPayments\Pages\ViewSupplierPayment;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\Repeater;
use Livewire\Livewire;

/*
 * Alur UI Filament Fase 7: semua aksi lewat action domain.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Jakarta'));
    $this->company = $this->createCompany();
    $this->owner = $this->ownerOf($this->company);
    $this->actingInCompany($this->owner, $this->company);
    $this->inCompany($this->company);
    $this->undoRepeaterFake = Repeater::fake();
});

afterEach(function () {
    ($this->undoRepeaterFake)();
});

it('membuat, mengubah, dan memposting kas keluar dengan PPN dan PPh lewat form', function () {
    $this->makePkp();
    $vendor = $this->supplier('SUP-01', ['is_pkp' => true]);

    Livewire::test(CreateCashOut::class)
        ->fillForm([
            'date' => '2026-12-10',
            'branch_id' => $this->branchId(),
            'cash_bank_account_id' => $this->cashBankId(),
            'supplier_id' => $vendor->id,
            'vat_rate_id' => $this->taxRateId('PPN12'),
            'prices_include_vat' => false,
            'withholding_rate_id' => $this->taxRateId('PPH23-2'),
            'lines' => [
                ['account_id' => $this->accountId('6-9000'), 'description' => 'Jasa servis AC', 'amount' => '1000000', 'is_vat_applicable' => true, 'is_withholding_applicable' => true],
            ],
        ])
        ->assertSee('Rp 1.090.000')
        ->call('create')
        ->assertHasNoFormErrors();

    $draft = CashOut::query()->sole();
    expect($draft->amount->toDecimalString())->toBe('1090000.00')
        ->and($draft->withholding->toDecimalString())->toBe('20000.00');

    Livewire::test(EditCashOut::class, ['record' => $draft->getRouteKey()])
        ->assertFormSet(['supplier_id' => $vendor->id])
        ->fillForm(['lines' => [
            ['account_id' => $this->accountId('6-9000'), 'description' => 'Jasa servis AC', 'amount' => '2000000', 'is_vat_applicable' => true, 'is_withholding_applicable' => true],
        ]])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($draft->fresh()->amount->toDecimalString())->toBe('2180000.00');

    Livewire::test(ViewCashOut::class, ['record' => $draft->getRouteKey()])
        ->callAction('post')
        ->assertNotified('Dokumen CO/PST/2026/12/00001 diposting.');

    $posted = $draft->fresh();
    expect($posted->status)->toBe(SalesDocumentStatus::Posted)
        ->and($this->journalRows($posted->journal))->toEqualCanonicalizing([
            ['6-9000', '2000000.00', '0.00'],
            ['1-1500', '220000.00', '0.00'],
            ['2-1400', '0.00', '40000.00'],
            ['1-1101', '0.00', '2180000.00'],
        ]);

    Livewire::test(ViewCashOut::class, ['record' => $posted->getRouteKey()])
        ->assertActionHidden('post')
        ->assertActionHidden('edit')
        ->assertActionHidden('delete');
});

it('menolak akun yang tidak diizinkan di form kas masuk', function () {
    Livewire::test(CreateCashIn::class)
        ->fillForm([
            'date' => '2026-12-10',
            'branch_id' => $this->branchId(),
            'cash_bank_account_id' => $this->cashBankId(),
            'lines' => [['account_id' => $this->accountId('1-1300'), 'description' => null, 'amount' => '1000']],
        ])
        ->call('create')
        ->assertHasFormErrors();

    expect(CashIn::query()->count())->toBe(0);

    Livewire::test(CreateCashIn::class)
        ->fillForm([
            'date' => '2026-12-10',
            'branch_id' => $this->branchId(),
            'cash_bank_account_id' => $this->cashBankId(),
            'counterparty' => 'Bank Mandiri',
            'lines' => [['account_id' => $this->accountId('7-1000'), 'description' => 'Bunga', 'amount' => '125000']],
        ])
        ->assertSee('Rp 125.000')
        ->call('create')
        ->assertHasNoFormErrors();

    Livewire::test(ViewCashIn::class, ['record' => CashIn::query()->sole()->getRouteKey()])
        ->callAction('post')
        ->assertNotified('Dokumen CI/PST/2026/12/00001 diposting.');
});

it('membuat transfer dengan biaya admin lewat form', function () {
    Livewire::test(CreateCashTransfer::class)
        ->fillForm([
            'date' => '2026-12-10',
            'branch_id' => $this->branchId(),
            'cash_bank_account_id' => $this->cashBankId('1-1201'),
            'to_cash_bank_account_id' => $this->cashBankId('1-1101'),
            'amount' => '500000',
            'fee' => '6500',
        ])
        ->assertSee('Rp 506.500')
        ->call('create')
        ->assertHasNoFormErrors();

    $draft = CashTransfer::query()->sole();

    Livewire::test(ViewCashTransfer::class, ['record' => $draft->getRouteKey()])
        ->callAction('post')
        ->assertNotified('Dokumen TRF/PST/2026/12/00001 diposting.');

    expect($this->journalRows($draft->fresh()->journal))->toEqualCanonicalizing([
        ['1-1101', '500000.00', '0.00'],
        ['6-6000', '6500.00', '0.00'],
        ['1-1201', '0.00', '506500.00'],
    ]);
});

it('mengembalikan uang muka pelanggan dan supplier dari halaman dokumen', function () {
    $receipt = $this->receive($this->customer(), '2026-12-10', '80000', []);

    Livewire::test(ViewReceipt::class, ['record' => $receipt->getRouteKey()])
        ->assertActionVisible('refundDeposit')
        ->callAction('refundDeposit', ['date' => '2026-12-12', 'cash_bank_account_id' => $this->cashBankId(), 'amount' => '90000'])
        ->assertNotified('Jumlah harus lebih dari 0 dan tidak melebihi sisa uang muka Rp 80.000.');

    Livewire::test(ViewReceipt::class, ['record' => $receipt->getRouteKey()])
        ->callAction('refundDeposit', ['date' => '2026-12-12', 'cash_bank_account_id' => $this->cashBankId(), 'amount' => '80000'])
        ->assertHasNoActionErrors()
        ->assertNotified('Uang muka dikembalikan lewat CO/PST/2026/12/00001.');

    expect($receipt->fresh()->deposit_remaining->toDecimalString())->toBe('0.00');

    Livewire::test(ViewReceipt::class, ['record' => $receipt->getRouteKey()])
        ->assertActionHidden('refundDeposit');

    $payment = $this->pay($this->supplier(), '2026-12-10', '30000', []);

    Livewire::test(ViewSupplierPayment::class, ['record' => $payment->getRouteKey()])
        ->callAction('refundDeposit', ['date' => '2026-12-12', 'cash_bank_account_id' => $this->cashBankId('1-1201'), 'amount' => '30000'])
        ->assertNotified('Uang muka dikembalikan lewat CI/PST/2026/12/00001.');

    expect(CashIn::query()->sole()->source_id)->toBe($payment->id);
});

it('menampilkan saldo kas & bank per rekening dan cabang', function () {
    $this->cashIn([['account' => '3-1000', 'amount' => '7500000']], ['cash_bank_account_id' => $this->cashBankId('1-1201')]);

    Livewire::test(CashBalances::class)
        ->assertSee('Bank (rekening utama)')
        ->assertSee('Rp 7.500.000')
        ->set('filters.as_of', '2026-12-09')
        ->assertDontSee('Rp 7.500.000');

    // Tautan saldo ke buku besar mengisi akun, cabang, dan tanggal akhir.
    Livewire::withQueryParams(['account' => $this->accountId('1-1201'), 'branch' => $this->branchId(), 'until' => '2026-12-10'])
        ->test(GeneralLedger::class)
        ->assertSet('filters.account_id', $this->accountId('1-1201'))
        ->assertSet('filters.branch_id', $this->branchId())
        ->assertSee('01/12/2026')
        ->assertSee('10/12/2026')
        ->assertSee('Rp 7.500.000');
});
