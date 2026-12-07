<?php

declare(strict_types=1);

namespace App\Domain\Accounting\Enums;

/**
 * Kunci akun default per perusahaan (PRD 6.3). `purchase_expense` tambahan Fase 6 (D-071);
 * `tax_expense`, `owner_capital`, `owner_drawing` tambahan Fase 10 (D-097).
 */
enum AccountMappingKey: string
{
    case SalesRevenue = 'sales_revenue';
    case SalesReturn = 'sales_return';
    case SalesDiscount = 'sales_discount';
    case AccountsReceivable = 'accounts_receivable';
    case AccountsPayable = 'accounts_payable';
    case Inventory = 'inventory';
    case Cogs = 'cogs';
    case InventoryAdjustment = 'inventory_adjustment';
    case VatIn = 'vat_in';
    case VatOut = 'vat_out';
    case Pph21Payable = 'pph21_payable';
    case Pph23Payable = 'pph23_payable';
    case Pph42Payable = 'pph4_2_payable';
    case PphFinalUmkmPayable = 'pph_final_umkm_payable';
    case PrepaidTaxPph23 = 'prepaid_tax_pph23';
    case CustomerDeposit = 'customer_deposit';
    case SupplierDeposit = 'supplier_deposit';
    case RetainedEarnings = 'retained_earnings';
    case CurrentYearEarnings = 'current_year_earnings';
    case OpeningBalanceEquity = 'opening_balance_equity';
    case BankCharges = 'bank_charges';
    case PurchaseExpense = 'purchase_expense';
    case TaxExpense = 'tax_expense';
    case OwnerCapital = 'owner_capital';
    case OwnerDrawing = 'owner_drawing';

    public function label(): string
    {
        return __('accounting.mapping.'.$this->value);
    }

    /**
     * Kode akun bawaan dari template COA (PRD 6.3).
     */
    public function defaultAccountCode(): string
    {
        return match ($this) {
            self::SalesRevenue => '4-1000',
            self::SalesReturn => '4-1100',
            self::SalesDiscount => '4-1200',
            self::AccountsReceivable => '1-1300',
            self::AccountsPayable => '2-1100',
            self::Inventory => '1-1400',
            self::Cogs => '5-1000',
            self::InventoryAdjustment => '5-2000',
            self::VatIn => '1-1500',
            self::VatOut => '2-1200',
            self::Pph21Payable => '2-1300',
            self::Pph23Payable => '2-1400',
            self::Pph42Payable => '2-1500',
            self::PphFinalUmkmPayable => '2-1600',
            self::PrepaidTaxPph23 => '1-1700',
            self::CustomerDeposit => '2-1700',
            self::SupplierDeposit => '1-1600',
            self::RetainedEarnings => '3-3000',
            self::CurrentYearEarnings => '3-4000',
            self::OpeningBalanceEquity => '3-9000',
            self::BankCharges => '6-6000',
            self::PurchaseExpense => '6-9000',
            self::TaxExpense => '6-7000',
            self::OwnerCapital => '3-1000',
            self::OwnerDrawing => '3-2000',
        };
    }

    /**
     * Tipe akun yang boleh dipetakan ke kunci ini, agar akun default tidak salah golongan.
     *
     * @return list<AccountType>
     */
    public function allowedTypes(): array
    {
        return match ($this) {
            self::SalesRevenue, self::SalesReturn, self::SalesDiscount => [AccountType::Revenue],
            self::AccountsReceivable, self::Inventory, self::VatIn, self::PrepaidTaxPph23, self::SupplierDeposit => [AccountType::Asset],
            self::AccountsPayable, self::VatOut, self::Pph21Payable, self::Pph23Payable, self::Pph42Payable,
            self::PphFinalUmkmPayable, self::CustomerDeposit => [AccountType::Liability],
            self::Cogs, self::InventoryAdjustment => [AccountType::Cogs, AccountType::Expense],
            self::RetainedEarnings, self::CurrentYearEarnings, self::OpeningBalanceEquity,
            self::OwnerCapital, self::OwnerDrawing => [AccountType::Equity],
            self::BankCharges, self::TaxExpense => [AccountType::Expense, AccountType::OtherExpense],
            self::PurchaseExpense => [AccountType::Expense, AccountType::OtherExpense, AccountType::Cogs],
        };
    }
}
