<?php

declare(strict_types=1);

use App\Domain\Import\Enums\ImportStatus;
use App\Domain\Import\Enums\ImportType;
use App\Domain\Import\Models\ImportBatch;
use App\Domain\Import\Services\ImportAuthorization;
use App\Domain\Sales\Models\Customer;
use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Services\CurrentCompany;
use App\Filament\Pages\Settings\ImportData;
use App\Filament\Resources\ImportBatches\Pages\ListImportBatches;
use App\Filament\Resources\ImportBatches\Pages\ViewImportBatch;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
 * Halaman Impor Data & Riwayat Impor (PRD 10.1, D-093).
 */

beforeEach(function () {
    // Waktu test dimajukan; jangan biarkan Livewire menghapus file unggahan sementara yang dianggap lama.
    config(['livewire.temporary_file_upload.cleanup' => false]);
    config(['import.disk' => 'imports']);
    Storage::fake('imports');
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Jakarta'));
    $this->company = $this->createCompany();
    $this->owner = $this->ownerOf($this->company);
    $this->actingInCompany($this->owner, $this->company);
    $this->inCompany($this->company);
});

it('mengunggah file, menampilkan pratinjau error, lalu memproses baris valid', function () {
    $csv = "kode,nama,termin_hari\nPLG-201,Toko Satu,30\n,Tanpa Kode,\n";

    Livewire::test(ImportData::class)
        ->fillForm(['type' => ImportType::Customers->value, 'file' => UploadedFile::fake()->create('pelanggan.csv', $csv, 'text/csv')])
        ->call('save')
        ->assertHasNoFormErrors();

    $batch = ImportBatch::query()->sole();

    expect($batch->file_name)->toBe('pelanggan.csv')
        ->and($batch->valid_rows)->toBe(1)
        ->and(Customer::query()->count())->toBe(0);

    Livewire::test(ViewImportBatch::class, ['record' => $batch->getRouteKey()])
        ->assertSee('Baris yang salah')
        ->assertSee('Kolom kode wajib diisi.')
        ->assertActionVisible('error_file')
        ->callAction('run')
        ->assertNotified('Impor masuk antrean. Status diperbarui otomatis di Riwayat Impor.');

    expect($batch->fresh()->status)->toBe(ImportStatus::Completed)
        ->and(Customer::query()->where('code', 'PLG-201')->exists())->toBeTrue();

    Livewire::test(ListImportBatches::class)
        ->assertCanSeeTableRecords([$batch])
        ->assertTableActionHidden('run', $batch);
});

it('mengunduh template sesuai jenis data', function () {
    Livewire::test(ImportData::class)
        ->fillForm(['type' => ImportType::Journals->value])
        ->callAction('template')
        ->assertFileDownloaded('template-impor-journals.xlsx');
});

it('menampilkan pesan bila kolom wajib tidak ada', function () {
    Livewire::test(ImportData::class)
        ->fillForm(['type' => ImportType::Suppliers->value, 'file' => UploadedFile::fake()->create('s.csv', "kode\nA\n", 'text/csv')])
        ->call('save')
        ->assertNotified('Kolom wajib tidak ditemukan di baris header: nama. Gunakan template terbaru.');

    expect(ImportBatch::query()->count())->toBe(0);
});

it('admin hanya bisa memilih master pelanggan/supplier/produk; kasir tidak bisa membuka impor', function (CompanyRole $role, int $status, array $see, array $dontSee) {
    $member = $this->addMember($this->company, $role, [$this->branchId()]);
    $base = "/app/{$this->company->slug}";
    app(CurrentCompany::class)->forget();

    $response = $this->actingAs($member)->get("{$base}/impor-data")->assertStatus($status);
    $this->actingAs($member)->get("{$base}/riwayat-impor")->assertStatus($status);

    foreach ($see as $text) {
        $response->assertSee($text);
    }

    foreach ($dontSee as $text) {
        $response->assertDontSee($text);
    }

    if ($status === 200) {
        expect(array_keys(ImportAuthorization::options($member)))->toBe($role === CompanyRole::Admin
            ? ['customers', 'suppliers', 'products']
            : array_map(fn (ImportType $type): string => $type->value, ImportType::cases()));
    }
})->with([
    'admin' => [CompanyRole::Admin, 200, ['Pelanggan'], ['Saldo awal akun', 'Jurnal umum']],
    'akuntan' => [CompanyRole::Accountant, 200, ['Bagan akun'], []],
    'kasir' => [CompanyRole::Cashier, 403, [], []],
]);

it('batch milik perusahaan lain tidak bisa dibuka', function () {
    $batch = $this->previewImport(ImportType::Customers, [['kode' => 'X', 'nama' => 'X']]);
    $other = $this->createCompany();
    $otherOwner = $this->ownerOf($other);
    app(CurrentCompany::class)->forget();

    $this->actingAs($otherOwner)->get("/app/{$other->slug}/riwayat-impor/{$batch->id}")->assertNotFound();
});
