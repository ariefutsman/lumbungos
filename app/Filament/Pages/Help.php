<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\Pages\Accounting\AccountMappings;
use App\Filament\Pages\Accounting\ClosingPage;
use App\Filament\Pages\Accounting\OpeningBalances;
use App\Filament\Pages\CashBank\BankReconciliationPage;
use App\Filament\Pages\Inventory\StockBalances;
use App\Filament\Pages\Inventory\StockCard;
use App\Filament\Pages\Purchasing\PayableAging;
use App\Filament\Pages\Reports\BalanceSheet;
use App\Filament\Pages\Reports\GeneralLedger;
use App\Filament\Pages\Reports\IncomeStatement;
use App\Filament\Pages\Reports\TrialBalance;
use App\Filament\Pages\Sales\ReceivableAging;
use App\Filament\Pages\Tax\TaxSettings;
use App\Filament\Pages\Tax\VatRecap;
use App\Filament\Resources\Accounts\AccountResource;
use App\Filament\Resources\ActivityLogs\ActivityLogResource;
use App\Filament\Resources\BankStatementLines\BankStatementLineResource;
use App\Filament\Resources\CashIns\CashInResource;
use App\Filament\Resources\CashOuts\CashOutResource;
use App\Filament\Resources\CashTransfers\CashTransferResource;
use App\Filament\Resources\FiscalYears\FiscalYearResource;
use App\Filament\Resources\Journals\JournalResource;
use App\Filament\Resources\Members\MemberResource;
use App\Filament\Resources\PurchaseInvoices\PurchaseInvoiceResource;
use App\Filament\Resources\Receipts\ReceiptResource;
use App\Filament\Resources\SalesInvoices\SalesInvoiceResource;
use App\Filament\Resources\SalesReturns\SalesReturnResource;
use App\Filament\Resources\StockAdjustments\StockAdjustmentResource;
use App\Filament\Resources\StockOpnames\StockOpnameResource;
use App\Filament\Resources\StockTransfers\StockTransferResource;
use App\Filament\Resources\SupplierPayments\SupplierPaymentResource;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;

/**
 * Halaman bantuan singkat (Fase 12, PRD 14): panduan per topik dari `lang/id/help.php`, dengan tautan ke halaman
 * terkait yang hanya tampil bila pengguna boleh membukanya.
 */
class Help extends Page
{
    protected static ?string $slug = 'bantuan';

    protected static ?int $navigationSort = 1000;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQuestionMarkCircle;

    protected string $view = 'filament.pages.help';

    /**
     * Kunci tautan → kelas resource (halaman daftar) atau halaman Filament.
     *
     * @var array<string, class-string>
     */
    private const TARGETS = [
        'accounts' => AccountResource::class,
        'account_mappings' => AccountMappings::class,
        'tax_settings' => TaxSettings::class,
        'opening_balances' => OpeningBalances::class,
        'members' => MemberResource::class,
        'sales_invoices' => SalesInvoiceResource::class,
        'receipts' => ReceiptResource::class,
        'sales_returns' => SalesReturnResource::class,
        'receivable_aging' => ReceivableAging::class,
        'purchase_invoices' => PurchaseInvoiceResource::class,
        'supplier_payments' => SupplierPaymentResource::class,
        'payable_aging' => PayableAging::class,
        'cash_ins' => CashInResource::class,
        'cash_outs' => CashOutResource::class,
        'cash_transfers' => CashTransferResource::class,
        'bank_statements' => BankStatementLineResource::class,
        'bank_reconciliation' => BankReconciliationPage::class,
        'stock_balances' => StockBalances::class,
        'stock_adjustments' => StockAdjustmentResource::class,
        'stock_transfers' => StockTransferResource::class,
        'stock_opnames' => StockOpnameResource::class,
        'journals' => JournalResource::class,
        'activity_logs' => ActivityLogResource::class,
        'closing' => ClosingPage::class,
        'fiscal_years' => FiscalYearResource::class,
        'income_statement' => IncomeStatement::class,
        'balance_sheet' => BalanceSheet::class,
        'general_ledger' => GeneralLedger::class,
        'vat_recap' => VatRecap::class,
        'trial_balance' => TrialBalance::class,
        'stock_card' => StockCard::class,
    ];

    public static function getNavigationLabel(): string
    {
        return __('help.title');
    }

    public function getTitle(): string
    {
        return __('help.title');
    }

    public function getSubheading(): ?string
    {
        return __('help.subheading');
    }

    /**
     * @return list<array{key: string, title: string, intro: string|null, steps: list<string>, links: list<array{label: string, url: string}>}>
     */
    public function getSections(): array
    {
        $sections = [];

        foreach ((array) __('help.sections') as $key => $section) {
            $links = [];

            foreach ($section['links'] ?? [] as $link) {
                $url = $this->linkUrl($link);

                if ($url !== null) {
                    $links[] = ['label' => __('help.links.'.$link), 'url' => $url];
                }
            }

            $sections[] = [
                'key' => (string) $key,
                'title' => (string) $section['title'],
                'intro' => $section['intro'] ?? null,
                'steps' => array_values((array) $section['steps']),
                'links' => $links,
            ];
        }

        return $sections;
    }

    private function linkUrl(string $key): ?string
    {
        if ($key === 'company') {
            $tenant = Filament::getTenant();

            return $tenant !== null && auth()->user()?->can('update', $tenant) ? Filament::getTenantProfileUrl() : null;
        }

        $target = self::TARGETS[$key] ?? null;

        if ($target === null) {
            return null;
        }

        if (is_subclass_of($target, Resource::class)) {
            return $target::canViewAny() ? $target::getUrl() : null;
        }

        /** @var class-string<Page> $target */
        return $target::canAccess() ? $target::getUrl() : null;
    }
}
