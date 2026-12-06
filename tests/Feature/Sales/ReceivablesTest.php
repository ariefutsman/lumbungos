<?php

declare(strict_types=1);

use App\Domain\Sales\Actions\ApplyCustomerDepositAction;
use App\Domain\Sales\Actions\PostSalesInvoiceAction;
use App\Domain\Sales\Enums\PaymentStatus;
use App\Domain\Sales\Exceptions\SalesException;
use App\Domain\Sales\Services\CreditLimitService;
use App\Domain\Sales\Services\ReceivableService;
use App\Domain\Sales\Services\SalesSettingsService;
use App\Domain\Tenancy\Models\Plan;
use Carbon\CarbonImmutable;

/*
 * PRD 7.2 & 7.7: retur penjualan, uang muka pelanggan, kartu piutang, umur piutang, batas kredit.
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
    $this->buyer = $this->customer();
    $this->receivables = app(ReceivableService::class);
});

it('retur penjualan mengurangi piutang, mengembalikan stok dengan HPP faktur, dan membatasi qty', function () {
    $this->makePkp();
    $this->stockIn($this->product, '2026-12-01', '10', '10000');
    $invoice = $this->invoice($this->buyer, [
        'vat_rate_id' => $this->taxRateId('PPN12'),
        'lines' => [['product_id' => $this->product->id, 'quantity' => '4', 'unit_price' => '15000']],
    ]);
    $lineId = $invoice->lines->first()->id;

    $return = $this->salesReturn($invoice, '2026-12-11', [$lineId => '1']);

    expect($return->number)->toBe('SR/PST/2026/12/00001')
        ->and($return->total->toDecimalString())->toBe('16650.00')
        ->and($return->credited_to_deposit->toDecimalString())->toBe('0.00')
        ->and($this->journalRows($return->journal))->toEqualCanonicalizing([
            ['4-1100', '15000.00', '0.00'],
            ['2-1200', '1650.00', '0.00'],
            ['1-1400', '10000.00', '0.00'],
            ['1-1300', '0.00', '16650.00'],
            ['5-1000', '0.00', '10000.00'],
        ])
        ->and($this->stock($this->product))->toBe(['qty' => '7.0000', 'value' => '70000.00', 'avg' => '10000.000000'])
        ->and($invoice->refresh()->amount_due->toDecimalString())->toBe('49950.00')
        ->and($invoice->payment_status)->toBe(PaymentStatus::Unpaid)
        ->and((string) $invoice->lines->first()->refresh()->returned_quantity)->toBe('1.0000');

    expect(fn () => $this->salesReturn($invoice, '2026-12-11', [$lineId => '4']))
        ->toThrow(SalesException::class, 'Qty retur');

    // Faktur lunas lalu diretur: kelebihan menjadi uang muka pelanggan dan bisa dialokasikan ke faktur lain.
    $this->receive($this->buyer, '2026-12-12', '49950', [[$invoice, '49950']]);
    $full = $this->salesReturn($invoice, '2026-12-13', [$lineId => '3']);

    expect($full->credited_to_invoice->toDecimalString())->toBe('0.00')
        ->and($full->deposit_remaining->toDecimalString())->toBe('49950.00')
        ->and($this->stock($this->product)['qty'])->toBe('10.0000')
        ->and($this->stock($this->product)['value'])->toBe('100000.00');

    $next = $this->invoice($this->buyer, ['lines' => [['product_id' => $this->service->id, 'quantity' => '1', 'unit_price' => '30000']]]);
    $allocation = app(ApplyCustomerDepositAction::class)->execute($this->owner, $full, ['date' => '2026-12-14', 'sales_invoice_id' => $next->id, 'amount' => '30000']);

    expect($this->journalRows($allocation->journal))->toEqualCanonicalizing([
        ['2-1700', '30000.00', '0.00'],
        ['1-1300', '0.00', '30000.00'],
    ])
        ->and($next->refresh()->payment_status)->toBe(PaymentStatus::Paid)
        ->and($full->refresh()->deposit_remaining->toDecimalString())->toBe('19950.00');

    expect(fn () => app(ApplyCustomerDepositAction::class)->execute($this->owner, $full, ['date' => '2026-12-14', 'sales_invoice_id' => $next->id, 'amount' => '1']))
        ->toThrow(SalesException::class);
});

it('skenario 15.3: pembayaran sebagian masuk kolom umur 31–60 hari', function () {
    $invoice = $this->invoice($this->buyer, [
        'date' => '2026-10-01',
        'lines' => [['product_id' => $this->service->id, 'quantity' => '1', 'unit_price' => '1000000']],
    ]);
    expect($invoice->due_date->toDateString())->toBe('2026-10-31');

    $this->receive($this->buyer, '2026-12-01', '400000', [[$invoice, '400000']]);

    $aging = $this->receivables->aging(CarbonImmutable::parse('2026-12-15'));
    $row = $aging->sole();

    expect($row['customer']->id)->toBe($this->buyer->id)
        ->and(collect($row['buckets'])->map->toDecimalString()->all())->toBe([
            'current' => '0.00', 'd1_30' => '0.00', 'd31_60' => '600000.00', 'd61_90' => '0.00', 'over_90' => '0.00',
        ])
        ->and($row['total']->toDecimalString())->toBe('600000.00')
        ->and($invoice->refresh()->isOverdue())->toBeTrue();

    // Umur per tanggal sebelum pembayaran: masih 1.000.000 di 1–30 hari.
    $before = $this->receivables->aging(CarbonImmutable::parse('2026-11-30'))->sole();
    expect($before['buckets']['d1_30']->toDecimalString())->toBe('1000000.00');
});

it('kartu piutang dibaca dari buku besar dengan saldo berjalan', function () {
    $this->invoice($this->buyer, ['kind' => 'opening', 'branch_id' => $this->branchId(), 'opening_amount' => '500000', 'date' => '2026-11-30', 'warehouse_id' => null]);
    $invoice = $this->invoice($this->buyer, ['lines' => [['product_id' => $this->service->id, 'quantity' => '1', 'unit_price' => '300000']]]);
    $this->receive($this->buyer, '2026-12-12', '200000', [[$invoice, '200000']]);
    $other = $this->customer('PLG-02');
    $this->invoice($other, ['lines' => [['product_id' => $this->service->id, 'quantity' => '1', 'unit_price' => '999000']]]);

    $card = $this->receivables->card($this->buyer, CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-31'));

    expect($card['opening']->toDecimalString())->toBe('500000.00')
        ->and($card['rows']->map(fn ($row) => [$row->debit->toDecimalString(), $row->credit->toDecimalString(), $row->balance->toDecimalString()])->all())->toBe([
            ['300000.00', '0.00', '800000.00'],
            ['0.00', '200000.00', '600000.00'],
        ])
        ->and($card['closing']->toDecimalString())->toBe('600000.00')
        ->and($this->receivables->outstanding($this->buyer)->toDecimalString())->toBe('600000.00');
});

it('batas kredit: peringatan secara bawaan, blokir bila pengaturan aktif', function () {
    $limited = $this->customer('PLG-LIM', ['credit_limit' => '1000000']);
    $this->invoice($limited, ['lines' => [['product_id' => $this->service->id, 'quantity' => '1', 'unit_price' => '800000']]]);
    $draft = $this->draftInvoice($limited, ['lines' => [['product_id' => $this->service->id, 'quantity' => '1', 'unit_price' => '300000']]]);

    expect(app(CreditLimitService::class)->warning($draft))->toContain('melebihi batas kredit');

    app(SalesSettingsService::class)->setBlockOverCreditLimit(true);
    expect(fn () => app(PostSalesInvoiceAction::class)->execute($this->owner, $draft))
        ->toThrow(SalesException::class, 'melebihi batas kredit');

    app(SalesSettingsService::class)->setBlockOverCreditLimit(false);
    expect(app(PostSalesInvoiceAction::class)->execute($this->owner, $draft)->isPosted())->toBeTrue();
});

it('menolak pelunasan melebihi sisa piutang dan uang diterima', function () {
    $invoice = $this->invoice($this->buyer, ['lines' => [['product_id' => $this->service->id, 'quantity' => '1', 'unit_price' => '100000']]]);

    expect(fn () => $this->receive($this->buyer, '2026-12-12', '200000', [[$invoice, '150000']]))
        ->toThrow(SalesException::class, 'melebihi sisa piutangnya')
        ->and(fn () => $this->receive($this->buyer, '2026-12-12', '50000', [[$invoice, '100000']]))
        ->toThrow(SalesException::class, 'melebihi uang yang diterima');
});
