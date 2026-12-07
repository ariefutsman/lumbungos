<?php

declare(strict_types=1);

use App\Domain\CashBank\Enums\BankLineStatus;
use App\Domain\CashBank\Models\BankImportProfile;
use App\Domain\CashBank\Models\BankReconciliation;
use App\Domain\CashBank\Models\BankRule;
use App\Domain\CashBank\Models\BankStatementLine;
use App\Domain\CashBank\Models\CashTransaction;
use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Services\CurrentCompany;
use App\Filament\Pages\CashBank\BankReconciliationPage;
use App\Filament\Resources\BankImportProfiles\Pages\ListBankImportProfiles;
use App\Filament\Resources\BankRules\Pages\CreateBankRule;
use App\Filament\Resources\BankStatementLines\Pages\ListBankStatementLines;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
 * Halaman Mutasi Bank, Profil Impor, Aturan Bank, dan Rekonsiliasi (PRD 10.2).
 */

beforeEach(function () {
    // Waktu test dimajukan; jangan biarkan Livewire menghapus file unggahan sementara yang dianggap lama.
    config(['livewire.temporary_file_upload.cleanup' => false]);
    Storage::fake(config('import.disk'));
    $this->travelTo(CarbonImmutable::parse('2026-12-20 10:00', 'Asia/Jakarta'));
    $this->company = $this->createCompany();
    $this->owner = $this->ownerOf($this->company);
    $this->actingInCompany($this->owner, $this->company);
    $this->inCompany($this->company);
    $this->bankId = $this->cashBankId('1-1201');
});

it('mengimpor mutasi lewat modal, membuat transaksi dari mutasi, dan merekonsiliasi', function () {
    $csv = "Tanggal;Keterangan;Masuk;Keluar;Saldo\n01/12/2026;SETORAN MODAL;1.000.000,00;;1.000.000,00\n05/12/2026;BIAYA ADM;;10.000,00;990.000,00\n";
    $this->cashIn([['account' => '3-1000', 'amount' => '1000000']], ['date' => '2026-12-01', 'cash_bank_account_id' => $this->bankId]);

    Livewire::test(ListBankStatementLines::class)
        ->callAction('import', [
            'cash_bank_account_id' => $this->bankId,
            'bank_import_profile_id' => $this->generalProfileId(),
            'file' => UploadedFile::fake()->create('mutasi.csv', $csv, 'text/csv'),
        ])
        ->assertNotified('2 mutasi baru diimpor, 1 sudah cocok.');

    $adm = BankStatementLine::query()->where('description', 'BIAYA ADM')->sole();

    Livewire::test(ListBankStatementLines::class)
        ->assertCanSeeTableRecords(BankStatementLine::query()->get())
        ->assertTableActionVisible('create_transaction', $adm)
        ->callTableAction('create_transaction', $adm, [])
        ->assertNotified('Transaksi dibuat, diposting, dan dicocokkan.');

    expect($adm->fresh()->status)->toBe(BankLineStatus::Created)
        ->and(CashTransaction::query()->latest('id')->first()->lines()->first()->account->code)->toBe('6-6000');

    Livewire::test(BankReconciliationPage::class)
        ->fillForm(['cash_bank_account_id' => $this->bankId, 'date' => '2026-12-31'])
        ->assertSee('Seimbang')
        ->callAction('save')
        ->assertNotified('Rekonsiliasi disimpan.');

    expect(BankReconciliation::query()->sole()->bank_balance->toDecimalString())->toBe('990000.00');
});

it('profil bisa disalin dan aturan bank dibuat lewat form', function () {
    $profile = BankImportProfile::query()->where('name', 'BCA (CSV)')->sole();

    Livewire::test(ListBankImportProfiles::class)->callTableAction('copy', $profile);
    expect(BankImportProfile::query()->where('name', 'BCA (CSV) (salinan)')->exists())->toBeTrue();

    Livewire::test(CreateBankRule::class)
        ->fillForm(['keyword' => 'PAJAK', 'direction' => 'out', 'account_id' => $this->accountId('6-7000'), 'priority' => 10])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(BankRule::query()->where('keyword', 'PAJAK')->sole()->priority)->toBe(10);
});

it('hak akses halaman bank sesuai peran', function (CompanyRole $role, int $lines, int $reconcile, int $rules) {
    $member = $this->addMember($this->company, $role, [$this->branchId()]);
    $base = "/app/{$this->company->slug}";
    app(CurrentCompany::class)->forget();

    $this->actingAs($member)->get("{$base}/mutasi-bank")->assertStatus($lines);
    $this->actingAs($member)->get("{$base}/rekonsiliasi-bank")->assertStatus($reconcile);
    $this->actingAs($member)->get("{$base}/aturan-bank")->assertStatus($rules);
})->with([
    'admin' => [CompanyRole::Admin, 200, 403, 403],
    'akuntan' => [CompanyRole::Accountant, 200, 200, 200],
    'kasir' => [CompanyRole::Cashier, 403, 403, 403],
]);

it('admin melihat mutasi tetapi tanpa tombol cocokkan', function () {
    $this->importStatement([['05/12/2026', 'BIAYA ADM', '', '1.000,00']]);
    $admin = $this->addMember($this->company, CompanyRole::Admin, [$this->branchId()]);
    $this->actingInCompany($admin, $this->company);
    $line = BankStatementLine::query()->sole();

    Livewire::test(ListBankStatementLines::class)
        ->assertCanSeeTableRecords([$line])
        ->assertTableActionHidden('match', $line)
        ->assertTableActionHidden('create_transaction', $line)
        ->assertActionVisible('import')
        ->assertActionHidden('auto_match');
});
