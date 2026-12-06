<?php

declare(strict_types=1);

use App\Domain\Accounting\Enums\JournalStatus;
use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Accounting\Services\LedgerService;
use App\Domain\Inventory\Enums\StockMovementType;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Period\Enums\PeriodStatus;
use App\Domain\Period\Models\Period;
use App\Domain\Sales\Actions\ApplyCustomerDepositAction;
use App\Domain\Sales\Actions\VoidDepositAllocationAction;
use App\Domain\Sales\Actions\VoidSalesDocumentAction;
use App\Domain\Sales\Enums\PaymentStatus;
use App\Domain\Sales\Enums\SalesDocumentStatus;
use App\Domain\Sales\Services\ReceivableService;
use App\Domain\Shared\Exceptions\VoidException;
use App\Domain\Tenancy\Enums\CompanyRole;
use Carbon\CarbonImmutable;

/*
 * PRD 8 & skenario 15.6: void dokumen penjualan membalik jurnal, mengembalikan stok, dan laporan kembali seperti semula.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Jakarta'));
    $this->company = $this->createCompany();
    $this->owner = $this->ownerOf($this->company);
    $this->actingAs($this->owner);
    $this->inCompany($this->company);
    $this->void = fn (object $document, ?string $reason = 'Salah input') => app(VoidSalesDocumentAction::class)->execute($this->owner, $document, $reason);
    $this->balances = fn (string $date = '2026-12-31'): array => collect(app(LedgerService::class)->trialBalance(CarbonImmutable::parse($date))->rows)
        ->mapWithKeys(fn ($row): array => [$row->account->code => $row->balance->toDecimalString()])
        ->all();
});

it('skenario 15.6: void faktur penjualan membalik jurnal, mengembalikan stok, dan laporan kembali seperti sebelum faktur', function () {
    $product = $this->stockProduct();
    $this->stockIn($product, '2026-12-01', '10', '10000');
    $before = ($this->balances)();
    $stockBefore = $this->stock($product);

    $invoice = $this->invoice($this->customer(), ['lines' => [['product_id' => $product->id, 'quantity' => '4', 'unit_price' => '15000']]]);
    expect($this->stock($product)['qty'])->toBe('6.0000');

    $voided = ($this->void)($invoice, 'Pelanggan batal');

    expect($voided->status)->toBe(SalesDocumentStatus::Void)
        ->and($voided->void_reason)->toBe('Pelanggan batal')
        ->and($voided->voided_by)->toBe($this->owner->id)
        ->and($voided->voided_at)->not->toBeNull()
        ->and($voided->journal->status)->toBe(JournalStatus::Void)
        ->and($this->stock($product))->toBe($stockBefore)
        ->and(($this->balances)())->toBe($before);

    $reversal = Journal::query()->where('reversed_journal_id', $invoice->journal_id)->sole();
    expect($reversal->date->toDateString())->toBe('2026-12-10')
        ->and($reversal->description)->toContain('Pelanggan batal');

    $movement = StockMovement::query()->where('type', StockMovementType::Void->value)->sole();
    expect($movement->reversedMovement->type)->toBe(StockMovementType::Sale)
        ->and((string) $movement->qty_in)->toBe('4.0000')
        ->and($movement->total_cost->toDecimalString())->toBe('40000.00');

    // Piutang pelanggan tidak lagi menghitung faktur yang di-void.
    expect(app(ReceivableService::class)->outstanding($invoice->customer)->toDecimalString())->toBe('0.00');

    expect(fn () => ($this->void)($voided))->toThrow(VoidException::class, 'sudah di-void');
});

it('void faktur bertanggal mundur menghitung ulang biaya rata-rata sesudahnya', function () {
    $product = $this->stockProduct();
    $this->stockIn($product, '2026-12-01', '10', '10000');
    $invoice = $this->invoice($this->customer(), ['date' => '2026-12-05', 'lines' => [['product_id' => $product->id, 'quantity' => '5', 'unit_price' => '15000']]]);
    $this->stockIn($product, '2026-12-06', '5', '16000');
    $later = $this->stockOut($product, '2026-12-08', '6');

    // Sebelum void: 5 sisa @10.000 + 5 @16.000 → avg 13.000, keluar 6 = 78.000.
    expect(StockMovement::query()->where('source_id', $later->id)->where('source_type', $later->getMorphClass())->sole()->total_cost->toDecimalString())->toBe('78000.00');

    ($this->void)($invoice);

    // Sesudah void: 10 @10.000 + 5 @16.000 → avg 12.000, keluar 6 = 72.000; selisih dijurnal koreksi.
    expect(StockMovement::query()->where('source_id', $later->id)->where('source_type', $later->getMorphClass())->sole()->total_cost->toDecimalString())->toBe('72000.00')
        ->and($this->stock($product))->toBe(['qty' => '9.0000', 'value' => '108000.00', 'avg' => '12000.000000']);

    $balances = ($this->balances)();
    expect($balances['1-1400'] ?? null)->toBe('108000.00');
});

it('menolak void faktur yang sudah dibayar atau diretur, dan mengizinkan setelah pembayarannya di-void', function () {
    $product = $this->stockProduct();
    $this->stockIn($product, '2026-12-01', '10', '10000');
    $buyer = $this->customer();
    $invoice = $this->invoice($buyer, ['lines' => [['product_id' => $product->id, 'quantity' => '4', 'unit_price' => '15000']]]);
    $receipt = $this->receive($buyer, '2026-12-11', '20000', [[$invoice, '20000']]);
    $return = $this->salesReturn($invoice, '2026-12-12', [$invoice->lines->first()->id => '1']);

    expect(fn () => ($this->void)($invoice))->toThrow(VoidException::class, $receipt->number);

    ($this->void)($receipt);
    expect($invoice->fresh()->amount_paid->toDecimalString())->toBe('0.00')
        ->and($receipt->allocations()->first()->is_posted)->toBeFalse()
        ->and($receipt->allocations()->first()->voided_at)->not->toBeNull();

    expect(fn () => ($this->void)($invoice))->toThrow(VoidException::class, 'retur '.$return->number);

    ($this->void)($return);
    expect($invoice->fresh()->lines->first()->returned_quantity)->toEqual('0.0000')
        ->and($invoice->fresh()->amount_due->toDecimalString())->toBe('60000.00')
        ->and($this->stock($product)['qty'])->toBe('6.0000');

    ($this->void)($invoice);
    expect($this->stock($product)['qty'])->toBe('10.0000')
        ->and($invoice->fresh()->status)->toBe(SalesDocumentStatus::Void);
});

it('menolak void penerimaan yang uang mukanya sudah dialokasikan sampai alokasinya di-void', function () {
    $buyer = $this->customer();
    $receipt = $this->receive($buyer, '2026-12-10', '50000', []);
    $invoice = $this->invoice($buyer, ['date' => '2026-12-11', 'lines' => [['product_id' => $this->serviceProduct()->id, 'quantity' => '1', 'unit_price' => '30000']]]);
    $allocation = app(ApplyCustomerDepositAction::class)->execute($this->owner, $receipt, ['date' => '2026-12-12', 'sales_invoice_id' => $invoice->id, 'amount' => '30000']);

    expect($invoice->fresh()->payment_status)->toBe(PaymentStatus::Paid)
        ->and(fn () => ($this->void)($receipt))->toThrow(VoidException::class, 'sudah dialokasikan')
        ->and(fn () => ($this->void)($invoice))->toThrow(VoidException::class, $receipt->number);

    $before = ($this->balances)('2026-12-11');
    app(VoidDepositAllocationAction::class)->execute($this->owner, $allocation, 'Salah faktur');

    expect($receipt->fresh()->deposit_remaining->toDecimalString())->toBe('50000.00')
        ->and($invoice->fresh()->amount_due->toDecimalString())->toBe('30000.00')
        ->and($allocation->fresh()->is_posted)->toBeFalse()
        ->and($allocation->journal->fresh()->status)->toBe(JournalStatus::Void)
        ->and(($this->balances)())->toBe($before)
        ->and(fn () => app(VoidDepositAllocationAction::class)->execute($this->owner, $allocation, 'lagi'))->toThrow(VoidException::class, 'bukan alokasi');

    ($this->void)($receipt);
    ($this->void)($invoice);
    expect(($this->balances)())->toBe([]);
});

it('mewajibkan alasan, hanya dokumen posted, periode terbuka, dan peran berwenang', function () {
    $buyer = $this->customer();
    $invoice = $this->invoice($buyer, ['lines' => [['product_id' => $this->serviceProduct()->id, 'quantity' => '1', 'unit_price' => '30000']]]);
    $draft = $this->draftInvoice($buyer, ['lines' => [['product_id' => $this->serviceProduct('JASA-02')->id, 'quantity' => '1', 'unit_price' => '1000']]]);

    expect(fn () => ($this->void)($invoice, '  '))->toThrow(VoidException::class, 'Alasan void wajib')
        ->and(fn () => ($this->void)($draft))->toThrow(VoidException::class, 'Hanya dokumen posted');

    $admin = $this->addMember($this->company, CompanyRole::Admin);
    expect(fn () => app(VoidSalesDocumentAction::class)->execute($admin, $invoice, 'x'))->toThrow(VoidException::class, 'tidak berwenang')
        ->and($admin->can('void', $invoice))->toBeFalse()
        ->and($this->owner->can('void', $invoice))->toBeTrue()
        ->and($this->owner->can('void', $draft))->toBeFalse();

    Period::query()->where('starts_on', '<=', '2026-12-10')->where('ends_on', '>=', '2026-12-10')->update(['status' => PeriodStatus::Closed->value]);

    expect(fn () => ($this->void)($invoice))->toThrow(AccountingException::class, 'ditutup')
        ->and($invoice->fresh()->status)->toBe(SalesDocumentStatus::Posted);
});
