<?php

declare(strict_types=1);

use App\Domain\Reporting\Enums\ExportFormat;
use App\Domain\Reporting\Jobs\ExportReportJob;
use App\Domain\Reporting\Services\ReportExportService;
use App\Domain\Reporting\Services\ReportRegistry;
use App\Domain\Reporting\Support\ReportFilters;
use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Services\CurrentCompany;
use App\Filament\Pages\Reports\BalanceSheet;
use App\Filament\Pages\Reports\GeneralJournal;
use App\Filament\Pages\Reports\IncomeStatement;
use App\Filament\Pages\Reports\SalesReportPage;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;

/*
 * Halaman laporan Fase 11, cetak/ekspor PDF & Excel, ekspor besar lewat antrean + notifikasi, hak akses per peran.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-03-10 10:00', 'Asia/Jakarta'));
    $this->company = $this->createCompany();
    $this->extendSubscription($this->company);
    $this->owner = $this->ownerOf($this->company);
    $this->actingInCompany($this->owner, $this->company);
    $this->inCompany($this->company);

    $this->postJournal('2026-03-02', [['1-1101', '10000000', '0'], ['3-1000', '0', '10000000']]);
    $this->postJournal('2026-03-03', [['1-1101', '2500000', '0'], ['4-1000', '0', '2500000']]);
    $this->postJournal('2026-03-04', [['6-1000', '400000', '0'], ['1-1101', '0', '400000']]);
});

it('semua laporan terdaftar bisa dibangun tanpa error untuk owner', function () {
    foreach (app(ReportRegistry::class)->all() as $class) {
        $report = app($class);
        $document = $report->document(ReportFilters::of([]), $this->owner);

        expect($report->authorize($this->owner))->toBeTrue()
            ->and($document->title)->not->toBe('');
    }
});

it('semua halaman laporan baru terbuka untuk owner', function () {
    $base = "/app/{$this->company->slug}";
    app(CurrentCompany::class)->forget();

    foreach (['laporan/laba-rugi', 'laporan/neraca', 'laporan/arus-kas', 'laporan/perubahan-ekuitas', 'laporan/penjualan', 'laporan/pembelian',
        'laporan/nilai-persediaan', 'laporan/stok-minimum', 'laporan/pergerakan-stok', 'laporan/kas-harian',
        'pajak/rekap-ppn', 'pajak/faktur-pajak', 'pajak/rekap-pph', 'pajak/rekap-pph-final',
        'laporan/jurnal-umum', 'laporan/neraca-saldo', 'buku-besar', 'umur-piutang', 'umur-utang', 'saldo-stok', 'kartu-stok'] as $path) {
        $this->actingAs($this->owner)->get("{$base}/{$path}")->assertOk();
    }
});

it('laba rugi & neraca tampil dengan angka dan badge seimbang', function () {
    Livewire::test(IncomeStatement::class)
        ->assertSee('Laba Rugi')
        ->assertSee('Rp 2.500.000')
        ->assertSee('Rp 2.100.000');

    Livewire::test(BalanceSheet::class)
        ->assertSee('Seimbang')
        ->assertSee('Laba (rugi) tahun berjalan')
        ->assertSee('Rp 12.100.000');
});

it('ekspor PDF dan Excel langsung diunduh dengan isi yang sama', function () {
    Livewire::test(IncomeStatement::class)
        ->callAction('exportPdf')
        ->assertFileDownloaded(contentType: 'application/pdf');

    $exports = app(ReportExportService::class);
    $document = app(ReportRegistry::class)->get('laba-rugi')->document(ReportFilters::of(['from' => '2026-01-01', 'until' => '2026-03-31']), $this->owner);
    $path = tempnam(sys_get_temp_dir(), 'xlsx');
    file_put_contents($path, $exports->render($document, ExportFormat::Excel));
    $sheet = IOFactory::load($path)->getActiveSheet();
    @unlink($path);

    $values = collect($sheet->toArray(null, false, false))->flatten()->filter()->values();
    expect($values)->toContain('Laba Rugi')
        ->and($values)->toContain('Laba bersih')
        ->and($values)->toContain(2100000);

    expect(substr($exports->render($document, ExportFormat::Pdf), 0, 4))->toBe('%PDF');
});

it('cetak membuka PDF inline lewat rute panel', function () {
    app(CurrentCompany::class)->forget();

    $response = $this->actingAs($this->owner)->get("/app/{$this->company->slug}/laporan/cetak/neraca?filters[as_of]=2026-03-31");

    $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($response->headers->get('Content-Disposition'))->toStartWith('inline');
});

it('ekspor di atas ambang baris dikirim ke antrean', function () {
    config(['reports.export_queue_threshold' => 2]);
    Queue::fake();

    Livewire::test(GeneralJournal::class)
        ->callAction('exportExcel')
        ->assertNotified('Ekspor sedang disiapkan');

    Queue::assertPushed(ExportReportJob::class, fn (ExportReportJob $job) => $job->reportKey === 'jurnal-umum' && $job->format === ExportFormat::Excel);
});

it('job ekspor menyimpan file dan mengirim notifikasi dengan tautan unduh yang hanya bisa dipakai pemiliknya', function () {
    Storage::fake('local');

    (new ExportReportJob($this->company->id, $this->owner->id, 'jurnal-umum', ['from' => '2026-03-01', 'until' => '2026-03-31'], ExportFormat::Excel))
        ->handle(app(CurrentCompany::class), app(ReportExportService::class));

    $notification = $this->owner->notifications()->sole();
    $url = $notification->data['actions'][0]['url'];
    expect($notification->data['title'])->toBe('Ekspor laporan siap')
        ->and(Storage::disk('local')->allFiles("exports/{$this->company->id}/{$this->owner->id}"))->toHaveCount(1);

    app(CurrentCompany::class)->forget();
    $this->actingAs($this->owner)->get($url)->assertOk()->assertDownload();

    // Tanda tangan diubah → ditolak; user lain di perusahaan yang sama tidak menemukan filenya.
    $this->actingAs($this->owner)->get($url.'x')->assertForbidden();
    $accountant = $this->addMember($this->company, CompanyRole::Accountant);
    app(CurrentCompany::class)->forget();
    $this->flushSession();
    $this->actingAs($accountant)->get($url)->assertNotFound();
});

it('hak akses laporan keuangan dan penjualan per peran', function (CompanyRole $role, int $financial, int $sales, int $tax) {
    $member = $this->addMember($this->company, $role, [$this->branchId()]);
    $base = "/app/{$this->company->slug}";
    app(CurrentCompany::class)->forget();

    $this->actingAs($member)->get("{$base}/laporan/neraca")->assertStatus($financial);
    $this->actingAs($member)->get("{$base}/laporan/penjualan")->assertStatus($sales);
    $this->actingAs($member)->get("{$base}/pajak/rekap-ppn")->assertStatus($tax);
    $this->actingAs($member)->get("{$base}/laporan/cetak/neraca")->assertStatus($financial);
})->with([
    'akuntan' => [CompanyRole::Accountant, 200, 200, 200],
    'admin' => [CompanyRole::Admin, 200, 200, 200],
    'kasir' => [CompanyRole::Cashier, 403, 200, 403],
]);

it('laporan perusahaan lain tidak ikut terhitung (isolasi tenant)', function () {
    $other = $this->createCompany();
    $this->extendSubscription($other);
    $this->inCompany($other);
    $this->postJournal('2026-03-05', [['1-1101', '99000000', '0'], ['4-1000', '0', '99000000']]);
    $this->inCompany($this->company);

    $income = app(ReportRegistry::class)->get('laba-rugi')->document(ReportFilters::of(['from' => '2026-01-01', 'until' => '2026-03-31']), $this->owner);
    $values = collect($income->sections[0]->rows)->map(fn ($row) => $row->cells[1]?->toDecimalString())->filter()->all();

    expect($values)->not->toContain('99000000.00')
        ->and($values)->toContain('2100000.00');
});

it('halaman laporan penjualan kasir hanya menampilkan transaksinya sendiri', function () {
    $cashier = $this->addMember($this->company, CompanyRole::Cashier, [$this->branchId()]);
    $this->actingInCompany($cashier, $this->company);

    Livewire::test(SalesReportPage::class)->assertSee('Hanya transaksi '.$cashier->name);
});
