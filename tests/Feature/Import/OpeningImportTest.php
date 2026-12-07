<?php

declare(strict_types=1);

use App\Domain\Accounting\Enums\JournalOrigin;
use App\Domain\Accounting\Enums\JournalStatus;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Accounting\Services\LedgerService;
use App\Domain\Import\Actions\RunImportAction;
use App\Domain\Import\Enums\ImportStatus;
use App\Domain\Import\Enums\ImportType;
use App\Domain\Import\Exceptions\ImportException;
use App\Domain\Import\Jobs\ProcessImportJob;
use App\Domain\Inventory\Enums\StockAdjustmentKind;
use App\Domain\Inventory\Models\StockAdjustment;
use App\Domain\Purchasing\Models\PurchaseInvoice;
use App\Domain\Sales\Models\SalesInvoice;
use App\Domain\Tenancy\Models\Plan;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;

/*
 * PRD 10.1: saldo awal & jurnal umum diimpor atomik. Satu baris salah = tidak ada yang tersimpan.
 */

beforeEach(function () {
    Storage::fake(config('import.disk'));
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Jakarta'));
    $this->company = $this->createCompany();
    $this->company->subscriptions()->update(['plan_id' => Plan::query()->where('code', 'bisnis')->value('id')]);
    $this->owner = $this->ownerOf($this->company);
    $this->actingAs($this->owner);
    $this->inCompany($this->company);
    $this->balances = fn (): array => collect(app(LedgerService::class)->trialBalance(CarbonImmutable::parse('2026-12-31'))->rows)
        ->mapWithKeys(fn ($row): array => [$row->account->code => $row->balance->toDecimalString()])
        ->all();
});

it('saldo awal akun: dikelompokkan per cabang, selisih ke ekuitas saldo awal, dan mengganti saldo awal lama', function () {
    $bandung = $this->bandungBranch();
    $rows = [
        ['kode_cabang' => 'PST', 'kode_akun' => '1-1101', 'debit' => '5000000'],
        ['kode_cabang' => 'PST', 'kode_akun' => '2-1800', 'kredit' => '1000000'],
        ['kode_cabang' => $bandung->code, 'kode_akun' => '1-1102', 'debit' => '250000'],
    ];

    $this->runImport(ImportType::OpeningBalances, $rows, ['date' => '01/01/2026']);
    $batch = $this->runImport(ImportType::OpeningBalances, [['kode_cabang' => 'PST', 'kode_akun' => '1-1101', 'debit' => '7000000']], ['date' => '01/01/2026']);

    expect($batch->status)->toBe(ImportStatus::Completed)
        ->and($batch->success_rows)->toBe(1)
        ->and(Journal::query()->where('origin', JournalOrigin::OpeningBalance->value)->where('status', JournalStatus::Posted->value)->count())->toBe(2)
        ->and(($this->balances)())->toMatchArray([
            '1-1101' => '7000000.00',
            '1-1102' => '250000.00',
            '3-9000' => '-7250000.00',
        ])
        ->and(($this->balances)())->not->toHaveKey('2-1800');
});

it('satu baris salah membuat seluruh impor atomik tidak bisa diproses', function () {
    $batch = $this->previewImport(ImportType::OpeningBalances, [
        ['kode_cabang' => 'PST', 'kode_akun' => '1-1101', 'debit' => '5000000'],
        ['kode_cabang' => 'PST', 'kode_akun' => '1-1100', 'debit' => '100'],
        ['kode_cabang' => 'PST', 'kode_akun' => '9-9999', 'debit' => '1', 'kredit' => '1'],
    ], ['date' => '01/01/2026']);

    expect($batch->valid_rows)->toBe(0)
        ->and($batch->isRunnable())->toBeFalse()
        ->and(collect($batch->errors)->pluck('row')->unique()->values()->all())->toBe([2, 3, 4])
        ->and(fn () => app(RunImportAction::class)->execute($this->owner, $batch))->toThrow(ImportException::class, 'semua atau tidak sama sekali')
        ->and(Journal::query()->count())->toBe(0);
});

it('error yang baru muncul saat proses membatalkan seluruh impor atomik', function () {
    Bus::fake();
    $customer = $this->customer();
    $batch = $this->previewImport(ImportType::OpeningReceivables, [
        ['kode_pelanggan' => 'PLG-01', 'kode_cabang' => 'PST', 'tanggal' => '01/01/2026', 'nilai' => '1000000'],
        ['kode_pelanggan' => 'PLG-01', 'kode_cabang' => 'PST', 'tanggal' => '01/01/2026', 'nilai' => '500000'],
    ]);
    app(RunImportAction::class)->execute($this->owner, $batch);
    Bus::assertDispatched(ProcessImportJob::class);

    $customer->update(['is_active' => false]);
    $customer->delete();
    app()->call([new ProcessImportJob($this->company->id, $batch->id), 'handle']);

    $batch->refresh();
    expect($batch->status)->toBe(ImportStatus::Failed)
        ->and($batch->success_rows)->toBe(0)
        ->and($batch->failed_rows)->toBe(2)
        ->and($batch->error_file_path)->not->toBeNull()
        ->and(SalesInvoice::query()->count())->toBe(0);
});

it('piutang dan utang awal: satu baris satu faktur saldo awal yang langsung diposting', function () {
    $this->customer();
    $this->supplier();

    $receivables = $this->runImport(ImportType::OpeningReceivables, [
        ['kode_pelanggan' => 'plg-01', 'kode_cabang' => 'PST', 'tanggal' => '01/01/2026', 'jatuh_tempo' => '15/01/2026', 'no_referensi' => 'INV-OLD-1', 'nilai' => '1000000'],
        ['kode_pelanggan' => 'PLG-01', 'kode_cabang' => 'PST', 'tanggal' => '2026-01-02', 'nilai' => '500000,50'],
    ]);
    $payables = $this->runImport(ImportType::OpeningPayables, [
        ['kode_supplier' => 'SUP-01', 'kode_cabang' => 'PST', 'tanggal' => '01/01/2026', 'nilai' => '750000'],
    ]);

    $invoice = SalesInvoice::query()->where('reference', 'INV-OLD-1')->sole();

    expect($receivables->success_rows)->toBe(2)
        ->and($payables->success_rows)->toBe(1)
        ->and($invoice->kind->value)->toBe('opening')
        ->and($invoice->status->value)->toBe('posted')
        ->and($invoice->due_date->toDateString())->toBe('2026-01-15')
        ->and(PurchaseInvoice::query()->sole()->status->value)->toBe('posted')
        ->and(($this->balances)())->toMatchArray([
            '1-1300' => '1500000.50',
            '2-1100' => '-750000.00',
        ]);
});

it('stok awal: baris dikelompokkan per gudang menjadi satu penyesuaian saldo awal yang diposting', function () {
    $product = $this->stockProduct('BRG-01');
    $other = $this->stockProduct('BRG-02');

    $batch = $this->runImport(ImportType::OpeningStock, [
        ['kode_gudang' => 'UTAMA', 'sku' => 'BRG-01', 'qty' => '10', 'biaya_per_unit' => '5000'],
        ['kode_gudang' => 'utama', 'sku' => 'brg-02', 'kode_satuan' => 'PCS', 'qty' => '2,5', 'biaya_per_unit' => '1000'],
    ], ['date' => '01/01/2026']);

    $adjustment = StockAdjustment::query()->sole();

    expect($batch->success_rows)->toBe(2)
        ->and($adjustment->kind)->toBe(StockAdjustmentKind::Opening)
        ->and($adjustment->lines()->count())->toBe(2)
        ->and($this->stock($product))->toMatchArray(['qty' => '10.0000', 'value' => '50000.00'])
        ->and($this->stock($other)['qty'])->toBe('2.5000')
        ->and(($this->balances)()['1-1400'])->toBe('52500.00');
});

it('tanggal saldo awal wajib dipilih', function () {
    expect(fn () => $this->previewImport(ImportType::OpeningStock, [['kode_gudang' => 'UTAMA', 'sku' => 'X', 'qty' => '1', 'biaya_per_unit' => '1']]))
        ->toThrow(ImportException::class, 'date wajib');
});

it('jurnal umum: dikelompokkan per nomor bukti, default draft, dan bisa langsung diposting', function () {
    $rows = [
        ['no_bukti' => 'JU-1', 'tanggal' => '10/12/2026', 'kode_cabang' => 'PST', 'keterangan' => 'Sewa', 'kode_akun' => '6-2000', 'debit' => '3000000'],
        ['no_bukti' => 'JU-1', 'tanggal' => '10/12/2026', 'kode_cabang' => 'PST', 'keterangan' => 'Sewa', 'kode_akun' => '1-1101', 'kredit' => '3000000', 'memo' => 'tunai'],
        ['no_bukti' => 'JU-2', 'tanggal' => '11/12/2026', 'kode_cabang' => 'PST', 'keterangan' => 'Listrik', 'kode_akun' => '6-3000', 'debit' => '200000'],
        ['no_bukti' => 'JU-2', 'tanggal' => '11/12/2026', 'kode_cabang' => 'PST', 'keterangan' => 'Listrik', 'kode_akun' => '1-1101', 'kredit' => '200000'],
    ];

    $draft = $this->runImport(ImportType::Journals, $rows);

    expect($draft->success_rows)->toBe(4)
        ->and(Journal::query()->where('status', JournalStatus::Draft->value)->count())->toBe(2)
        ->and(Journal::query()->where('reference', 'JU-1')->sole()->lines()->count())->toBe(2);

    Journal::query()->delete();
    $this->runImport(ImportType::Journals, $rows, ['post' => true]);

    expect(Journal::query()->where('status', JournalStatus::Posted->value)->count())->toBe(2)
        ->and(($this->balances)()['1-1101'])->toBe('-3200000.00');
});

it('jurnal tidak seimbang atau beda tanggal dalam satu nomor bukti ditolak untuk semua barisnya', function () {
    $batch = $this->previewImport(ImportType::Journals, [
        ['no_bukti' => 'JU-1', 'tanggal' => '10/12/2026', 'kode_cabang' => 'PST', 'keterangan' => 'A', 'kode_akun' => '6-2000', 'debit' => '100'],
        ['no_bukti' => 'JU-1', 'tanggal' => '10/12/2026', 'kode_cabang' => 'PST', 'keterangan' => 'A', 'kode_akun' => '1-1101', 'kredit' => '90'],
        ['no_bukti' => 'JU-2', 'tanggal' => '10/12/2026', 'kode_cabang' => 'PST', 'keterangan' => 'B', 'kode_akun' => '6-2000', 'debit' => '100'],
        ['no_bukti' => 'JU-2', 'tanggal' => '11/12/2026', 'kode_cabang' => 'PST', 'keterangan' => 'B', 'kode_akun' => '1-1101', 'kredit' => '100'],
        ['no_bukti' => 'JU-3', 'tanggal' => '10/12/2026', 'kode_cabang' => 'PST', 'keterangan' => 'C', 'kode_akun' => '6-2000', 'debit' => '100'],
        ['no_bukti' => 'JU-3', 'tanggal' => '10/12/2026', 'kode_cabang' => 'PST', 'keterangan' => 'C', 'kode_akun' => '1-1101', 'kredit' => '100'],
    ]);

    expect(collect($batch->errors)->pluck('row')->all())->toBe([2, 3, 4, 5])
        ->and($batch->valid_rows)->toBe(2)
        ->and($batch->isRunnable())->toBeFalse()
        ->and(Journal::query()->count())->toBe(0);
});
