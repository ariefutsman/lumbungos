<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Enums;

/**
 * Peran user di perusahaan (PRD Bagian 5). Disimpan sebagai role global spatie dan diberikan per perusahaan (teams).
 */
enum CompanyRole: string
{
    case Owner = 'owner';
    case Admin = 'admin';
    case Accountant = 'accountant';
    case Cashier = 'cashier';

    public function label(): string
    {
        return __('app.roles.'.$this->value);
    }

    /**
     * Kasir wajib terikat ke minimal satu cabang.
     */
    public function requiresBranch(): bool
    {
        return $this === self::Cashier;
    }

    /**
     * Matriks hak akses PRD Bagian 5.
     *
     * @return list<Permission>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Owner => Permission::cases(),
            self::Admin => [
                Permission::CompanyUpdate,
                Permission::BranchView, Permission::BranchManage,
                Permission::WarehouseView, Permission::WarehouseManage,
                Permission::UserView, Permission::UserManage,
                Permission::MasterView, Permission::MasterManage,
                Permission::SalesView, Permission::SalesCreate, Permission::SalesPost,
                Permission::PurchaseView, Permission::PurchaseCreate, Permission::PurchasePost,
                Permission::CashView, Permission::CashCreate, Permission::CashPost,
                Permission::InventoryView, Permission::InventoryManage,
                Permission::ImportRun,
                Permission::ReportFinancialView,
                Permission::ReportSalesDaily,
                Permission::AuditView,
            ],
            // Akuntan tidak punya akses Pengaturan (cabang, gudang, user) sesuai matriks PRD 5.
            self::Accountant => [
                Permission::MasterView, Permission::MasterManage,
                Permission::CoaManage,
                Permission::TaxManage,
                Permission::SalesView, Permission::SalesCreate, Permission::SalesPost,
                Permission::PurchaseView, Permission::PurchaseCreate, Permission::PurchasePost,
                Permission::CashView, Permission::CashCreate, Permission::CashPost,
                Permission::JournalView, Permission::JournalCreate, Permission::JournalPost, Permission::JournalVoid,
                Permission::DocumentVoid,
                Permission::InventoryView, Permission::InventoryManage,
                Permission::ImportRun,
                Permission::BankReconcile,
                Permission::PeriodCloseMonth,
                Permission::ReportFinancialView,
                Permission::ReportSalesDaily,
                Permission::AuditView,
            ],
            self::Cashier => [
                Permission::MasterView,
                Permission::SalesView, Permission::SalesCreate, Permission::SalesPost,
                Permission::CashView, Permission::CashCreate, Permission::CashPost,
                Permission::ReportSalesDaily,
            ],
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $role) {
            $options[$role->value] = $role->label();
        }

        return $options;
    }
}
