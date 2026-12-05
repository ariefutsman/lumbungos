<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Enums;

/**
 * Daftar permission aplikasi, format `modul.aksi` (PRD Bagian 5).
 *
 * Semua modul didaftarkan sejak Fase 1 agar fase berikutnya tinggal memakai.
 */
enum Permission: string
{
    // Pengaturan perusahaan, cabang, gudang
    case CompanyUpdate = 'company.update';
    case BranchView = 'branch.view';
    case BranchManage = 'branch.manage';
    case WarehouseView = 'warehouse.view';
    case WarehouseManage = 'warehouse.manage';

    // User & peran
    case UserView = 'user.view';
    case UserManage = 'user.manage';

    // Master pelanggan, supplier, produk
    case MasterView = 'master.view';
    case MasterManage = 'master.manage';

    // COA, mapping akun, pajak
    case CoaManage = 'coa.manage';
    case TaxManage = 'tax.manage';

    // Penjualan
    case SalesView = 'sales.view';
    case SalesCreate = 'sales.create';
    case SalesPost = 'sales.post';

    // Pembelian
    case PurchaseView = 'purchase.view';
    case PurchaseCreate = 'purchase.create';
    case PurchasePost = 'purchase.post';

    // Kas & bank (penerimaan / pembayaran)
    case CashView = 'cash.view';
    case CashCreate = 'cash.create';
    case CashPost = 'cash.post';

    // Jurnal umum, void, jurnal pembalik
    case JournalView = 'journal.view';
    case JournalCreate = 'journal.create';
    case JournalPost = 'journal.post';
    case JournalVoid = 'journal.void';
    case DocumentVoid = 'document.void';

    // Persediaan
    case InventoryView = 'inventory.view';
    case InventoryManage = 'inventory.manage';

    // Impor & bank
    case ImportRun = 'import.run';
    case BankReconcile = 'bank.reconcile';

    // Periode
    case PeriodCloseMonth = 'period.close_month';
    case PeriodCloseYear = 'period.close_year';
    case PeriodReopen = 'period.reopen';

    // Laporan
    case ReportFinancialView = 'report.financial_view';
    case ReportSalesDaily = 'report.sales_daily';

    // Audit
    case AuditView = 'audit.view';

    /**
     * Permission yang hanya membaca. Saat langganan habis (mode baca-saja) hanya ini yang tetap berlaku.
     */
    public function isReadOnly(): bool
    {
        return in_array($this, [
            self::BranchView,
            self::WarehouseView,
            self::UserView,
            self::MasterView,
            self::SalesView,
            self::PurchaseView,
            self::CashView,
            self::JournalView,
            self::InventoryView,
            self::ReportFinancialView,
            self::ReportSalesDaily,
            self::AuditView,
        ], true);
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $permission): string => $permission->value, self::cases());
    }
}
