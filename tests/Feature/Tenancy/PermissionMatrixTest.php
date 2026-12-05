<?php

declare(strict_types=1);

use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Enums\Permission;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Plan;
use App\Domain\Tenancy\Services\CurrentCompany;

/*
 * Matriks hak akses PRD Bagian 5.
 */

dataset('matrix', [
    // permission, owner, admin, akuntan, kasir
    'pengaturan perusahaan' => [Permission::CompanyUpdate, true, true, false, false],
    'kelola cabang' => [Permission::BranchManage, true, true, false, false],
    'kelola gudang' => [Permission::WarehouseManage, true, true, false, false],
    'kelola user' => [Permission::UserManage, true, true, false, false],
    'master (kelola)' => [Permission::MasterManage, true, true, true, false],
    'master (lihat)' => [Permission::MasterView, true, true, true, true],
    'COA & mapping' => [Permission::CoaManage, true, false, true, false],
    'pengaturan pajak' => [Permission::TaxManage, true, false, true, false],
    'penjualan' => [Permission::SalesPost, true, true, true, true],
    'pembelian' => [Permission::PurchasePost, true, true, true, false],
    'kas' => [Permission::CashPost, true, true, true, true],
    'jurnal manual' => [Permission::JournalCreate, true, false, true, false],
    'void' => [Permission::DocumentVoid, true, false, true, false],
    'persediaan' => [Permission::InventoryManage, true, true, true, false],
    'impor' => [Permission::ImportRun, true, true, true, false],
    'rekonsiliasi bank' => [Permission::BankReconcile, true, false, true, false],
    'tutup bulan' => [Permission::PeriodCloseMonth, true, false, true, false],
    'tutup tahun' => [Permission::PeriodCloseYear, true, false, false, false],
    'buka periode' => [Permission::PeriodReopen, true, false, false, false],
    'laporan keuangan' => [Permission::ReportFinancialView, true, true, true, false],
    'laporan penjualan harian' => [Permission::ReportSalesDaily, true, true, true, true],
    'audit log' => [Permission::AuditView, true, true, true, false],
]);

it('mengikuti matriks hak akses PRD 5', function (Permission $permission, bool $owner, bool $admin, bool $accountant, bool $cashier) {
    $company = $this->createCompany();
    // Paket Uji Coba hanya 3 user; test ini butuh 4.
    $company->subscriptions()->update(['plan_id' => Plan::query()->where('code', 'bisnis')->value('id')]);
    $branchId = app(CurrentCompany::class)->run($company, fn () => Branch::query()->value('id'));

    $users = [
        'owner' => [$this->ownerOf($company), $owner],
        'admin' => [$this->addMember($company, CompanyRole::Admin), $admin],
        'accountant' => [$this->addMember($company, CompanyRole::Accountant), $accountant],
        'cashier' => [$this->addMember($company, CompanyRole::Cashier, [$branchId]), $cashier],
    ];

    app(CurrentCompany::class)->run($company, function () use ($users, $permission) {
        foreach ($users as $role => [$user, $expected]) {
            expect($user->fresh()->can($permission->value))
                ->toBe($expected, "Peran {$role} untuk {$permission->value}");
        }
    });
})->with('matrix');

it('menolak semua permission tanpa konteks perusahaan', function () {
    $company = $this->createCompany();
    $owner = $this->ownerOf($company);

    app(CurrentCompany::class)->forget();

    expect($owner->can(Permission::BranchView->value))->toBeFalse();
});
