<?php

declare(strict_types=1);

use App\Domain\Accounting\Models\Account;
use App\Domain\Import\Actions\UploadImportAction;
use App\Domain\Import\Enums\ImportStatus;
use App\Domain\Import\Enums\ImportType;
use App\Domain\Import\Exceptions\ImportException;
use App\Domain\Import\Services\TemplateExporter;
use App\Domain\Inventory\Models\Product;
use App\Domain\Purchasing\Models\Supplier;
use App\Domain\Sales\Models\Customer;
use App\Domain\Tenancy\Models\Plan;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/*
 * PRD 10.1: impor master data per baris. Baris valid disimpan, baris salah masuk file error; kode yang ada tidak ditimpa.
 */

beforeEach(function () {
    Storage::fake(config('import.disk'));
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Jakarta'));
    $this->company = $this->createCompany();
    $this->company->subscriptions()->update(['plan_id' => Plan::query()->where('code', 'bisnis')->value('id')]);
    $this->owner = $this->ownerOf($this->company);
    $this->actingAs($this->owner);
    $this->inCompany($this->company);
});

it('pratinjau memeriksa semua baris tanpa menyimpan data apa pun', function () {
    $this->customer('PLG-LAMA');

    $batch = $this->previewImport(ImportType::Customers, [
        ['kode' => 'PLG-101', 'nama' => 'Toko A', 'limit_kredit' => '1.500.000', 'termin_hari' => '14', 'pkp' => 'ya'],
        ['kode' => 'plg-lama', 'nama' => 'Duplikat'],
        ['kode' => 'PLG-102', 'nama' => '', 'limit_kredit' => 'abc'],
    ]);

    expect($batch->status)->toBe(ImportStatus::Validated)
        ->and($batch->total_rows)->toBe(3)
        ->and($batch->valid_rows)->toBe(1)
        ->and(collect($batch->errors)->pluck('row')->unique()->values()->all())->toBe([3, 4])
        ->and(collect($batch->errors)->firstWhere('row', 4)['column'])->toBe('nama')
        ->and(Customer::query()->count())->toBe(1)
        ->and($batch->error_file_path)->not->toBeNull();

    $sheet = IOFactory::load(Storage::disk(config('import.disk'))->path($batch->error_file_path))->getActiveSheet();
    expect($sheet->getCell('A1')->getValue())->toBe('kode*')
        ->and($sheet->getCell('N1')->getValue())->toBe('Kesalahan')
        ->and($sheet->getCell('A2')->getValue())->toBe('plg-lama')
        ->and((string) $sheet->getCell('N2')->getValue())->toContain('[baris 3]')
        ->and($sheet->getHighestRow())->toBe(3);
});

it('proses menyimpan baris valid dan melewati baris salah', function () {
    $this->customer('PLG-LAMA');

    $batch = $this->runImport(ImportType::Customers, [
        ['kode' => 'PLG-101', 'nama' => 'Toko A', 'limit_kredit' => '1.500.000', 'termin_hari' => '14', 'pkp' => 'ya', 'kode_akun_piutang' => '1-1300'],
        ['kode' => 'PLG-LAMA', 'nama' => 'Tidak menimpa'],
    ]);

    $customer = Customer::query()->where('code', 'PLG-101')->sole();

    expect($batch->status)->toBe(ImportStatus::Completed)
        ->and($batch->success_rows)->toBe(1)
        ->and($batch->failed_rows)->toBe(1)
        ->and($customer->credit_limit->toDecimalString())->toBe('1500000.00')
        ->and($customer->payment_term_days)->toBe(14)
        ->and($customer->is_pkp)->toBeTrue()
        ->and(Customer::query()->where('code', 'PLG-LAMA')->value('name'))->toBe('Pelanggan PLG-LAMA');
});

it('mengimpor supplier', function () {
    $batch = $this->runImport(ImportType::Suppliers, [
        ['kode' => 'SUP-101', 'nama' => 'CV Makmur', 'kontak' => 'Budi', 'termin_hari' => '30'],
        ['kode' => 'SUP-102', 'nama' => 'PT Sentosa', 'pkp' => 'mungkin'],
    ]);

    expect($batch->success_rows)->toBe(1)
        ->and(Supplier::query()->where('code', 'SUP-101')->value('contact_person'))->toBe('Budi')
        ->and($batch->errors[0])->toMatchArray(['row' => 3, 'column' => 'pkp']);
});

it('mengimpor bagan akun dengan induk dari baris sebelumnya', function () {
    $batch = $this->runImport(ImportType::Accounts, [
        ['kode' => '1-1250', 'nama' => 'Bank Lain', 'kode_induk' => '1-1', 'header' => 'ya'],
        ['kode' => '1-1251', 'nama' => 'Bank BRI', 'kode_induk' => '1-1250', 'kas_bank' => 'ya'],
        ['kode' => '6-8000', 'nama' => 'Beban Pemasaran', 'tipe' => 'beban'],
        ['kode' => '6-8100', 'nama' => 'Tanpa tipe'],
        ['kode' => '1-1101', 'nama' => 'Duplikat', 'tipe' => 'asset'],
    ]);

    $bri = Account::query()->where('code', '1-1251')->sole();

    expect($batch->success_rows)->toBe(3)
        ->and($bri->parent->code)->toBe('1-1250')
        ->and($bri->is_cash_bank)->toBeTrue()
        ->and(Account::query()->where('code', '6-8000')->value('type')->value)->toBe('expense')
        ->and(collect($batch->errors)->pluck('row')->all())->toBe([5, 6]);
});

it('mengimpor produk dan menunjuk kolom yang salah', function () {
    $batch = $this->runImport(ImportType::Products, [
        ['sku' => 'BRG-101', 'nama' => 'Beras', 'tipe' => 'stock', 'kode_satuan' => 'pcs', 'harga_jual' => '75000', 'stok_minimum' => '2,5'],
        ['sku' => 'JSA-101', 'nama' => 'Servis', 'tipe' => 'Jasa', 'kode_satuan' => 'JAM'],
        ['sku' => 'BRG-102', 'nama' => 'Gula', 'tipe' => 'stock', 'kode_satuan' => 'KARUNG'],
        ['sku' => 'BRG-103', 'nama' => 'Minyak', 'tipe' => 'stock', 'kode_satuan' => 'LTR', 'harga_jual' => '10.000,555'],
    ]);

    expect($batch->success_rows)->toBe(2)
        ->and(Product::query()->where('sku', 'BRG-101')->value('min_stock'))->toBe('2.5000')
        ->and(Product::query()->where('sku', 'JSA-101')->value('type')->value)->toBe('service')
        ->and(collect($batch->errors)->map(fn (array $error): array => [$error['row'], $error['column']])->all())->toBe([[4, 'kode_satuan'], [5, 'harga_jual']]);
});

it('menolak file tanpa kolom wajib, kosong, terlalu banyak baris, atau format lain', function () {
    $disk = Storage::disk(config('import.disk'));

    expect(fn () => $this->previewImport(ImportType::Customers, [['kode' => 'A']]))->toThrow(ImportException::class, 'nama');
    expect($disk->allFiles('imports/test'))->toBe([]);

    config(['import.max_rows' => 2]);
    expect(fn () => $this->previewImport(ImportType::Customers, [['kode' => 'A', 'nama' => 'A'], ['kode' => 'B', 'nama' => 'B'], ['kode' => 'C', 'nama' => 'C']]))
        ->toThrow(ImportException::class, 'maksimal 2 baris');

    $path = $this->importFile([['kode' => 'A', 'nama' => 'A']]);
    expect(fn () => app(UploadImportAction::class)->execute($this->owner, ImportType::Customers, $path, 'data.pdf'))
        ->toThrow(ImportException::class, '.xlsx atau .csv');

    $empty = $this->importFile([], ['kode', 'nama']);
    expect(fn () => app(UploadImportAction::class)->execute($this->owner, ImportType::Customers, $empty, 'data.csv'))
        ->toThrow(ImportException::class, 'tidak berisi data');
});

it('membaca file xlsx dari template dengan header bertanda bintang', function () {
    $template = app(TemplateExporter::class)->export(ImportType::Suppliers);
    $spreadsheet = IOFactory::load($template);

    expect($spreadsheet->getSheetNames())->toBe(['Data', 'Petunjuk']);

    $spreadsheet->getActiveSheet()->setCellValueExplicit('A2', '007', 'str');
    (new Xlsx($spreadsheet))->save($template);
    Storage::disk(config('import.disk'))->put('imports/test/supplier.xlsx', (string) file_get_contents($template));

    $batch = app(UploadImportAction::class)->execute($this->owner, ImportType::Suppliers, 'imports/test/supplier.xlsx', 'supplier.xlsx');

    expect($batch->valid_rows)->toBe(1)->and($batch->errors)->toBe([]);
});
