<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Accounting\Enums\JournalStatus;
use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\DocumentNumberFormat;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Audit\Models\Activity;
use App\Domain\CashBank\Models\BankImportProfile;
use App\Domain\CashBank\Models\BankReconciliation;
use App\Domain\CashBank\Models\BankRule;
use App\Domain\CashBank\Models\BankStatement;
use App\Domain\CashBank\Models\BankStatementLine;
use App\Domain\CashBank\Models\CashBankAccount;
use App\Domain\CashBank\Models\CashIn;
use App\Domain\CashBank\Models\CashOut;
use App\Domain\CashBank\Models\CashTransaction;
use App\Domain\CashBank\Models\CashTransfer;
use App\Domain\Import\Models\ImportBatch;
use App\Domain\Inventory\Models\Product;
use App\Domain\Inventory\Models\ProductCategory;
use App\Domain\Inventory\Models\StockAdjustment;
use App\Domain\Inventory\Models\StockOpname;
use App\Domain\Inventory\Models\StockTransfer;
use App\Domain\Inventory\Models\Unit;
use App\Domain\Period\Models\FiscalYear;
use App\Domain\Period\Models\Period;
use App\Domain\Purchasing\Models\PurchaseInvoice;
use App\Domain\Purchasing\Models\PurchaseReturn;
use App\Domain\Purchasing\Models\Supplier;
use App\Domain\Purchasing\Models\SupplierPayment;
use App\Domain\Reporting\Reports;
use App\Domain\Reporting\Services\DashboardCache;
use App\Domain\Reporting\Services\ReportRegistry;
use App\Domain\Sales\Models\Customer;
use App\Domain\Sales\Models\Payment;
use App\Domain\Sales\Models\SalesInvoice;
use App\Domain\Sales\Models\SalesReturn;
use App\Domain\Tax\Models\TaxRate;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\CompanyMember;
use App\Domain\Tenancy\Models\Plan;
use App\Domain\Tenancy\Models\Subscription;
use App\Domain\Tenancy\Models\Warehouse;
use App\Domain\Tenancy\Services\AccessGate;
use App\Domain\Tenancy\Services\BranchAccess;
use App\Domain\Tenancy\Services\CurrentCompany;
use App\Filament\Http\Responses\LoginResponse;
use App\Models\User;
use App\Policies\AccountPolicy;
use App\Policies\ActivityPolicy;
use App\Policies\BankImportProfilePolicy;
use App\Policies\BankRulePolicy;
use App\Policies\BankStatementPolicy;
use App\Policies\BranchPolicy;
use App\Policies\CashBankAccountPolicy;
use App\Policies\CashDocumentPolicy;
use App\Policies\CompanyMemberPolicy;
use App\Policies\CompanyPolicy;
use App\Policies\CustomerPolicy;
use App\Policies\DocumentNumberFormatPolicy;
use App\Policies\FiscalYearPolicy;
use App\Policies\ImportBatchPolicy;
use App\Policies\JournalPolicy;
use App\Policies\PeriodPolicy;
use App\Policies\PlanPolicy;
use App\Policies\ProductCategoryPolicy;
use App\Policies\ProductPolicy;
use App\Policies\PurchaseDocumentPolicy;
use App\Policies\SalesDocumentPolicy;
use App\Policies\StockDocumentPolicy;
use App\Policies\SubscriptionPolicy;
use App\Policies\SupplierPolicy;
use App\Policies\TaxRatePolicy;
use App\Policies\UnitPolicy;
use App\Policies\WarehousePolicy;
use App\Support\Throttle\ActionThrottle;
use Filament\Auth\Http\Responses\Contracts\LoginResponse as LoginResponseContract;
use Filament\Events\TenantSet;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Konteks perusahaan berlaku per request/job, tidak boleh bocor antar request.
        $this->app->scoped(CurrentCompany::class);
        $this->app->scoped(BranchAccess::class);
        $this->app->singleton(ReportRegistry::class, fn (): ReportRegistry => new ReportRegistry([
            Reports\IncomeStatementReport::class,
            Reports\BalanceSheetReport::class,
            Reports\CashFlowReport::class,
            Reports\EquityChangesReport::class,
            Reports\GeneralJournalReport::class,
            Reports\GeneralLedgerReport::class,
            Reports\TrialBalanceReport::class,
            Reports\SalesReport::class,
            Reports\PurchaseReport::class,
            Reports\ReceivableAgingReport::class,
            Reports\PayableAgingReport::class,
            Reports\InventoryValueReport::class,
            Reports\BelowMinimumStockReport::class,
            Reports\StockMovementReport::class,
            Reports\StockBalancesReport::class,
            Reports\StockCardReport::class,
            Reports\DailyCashReport::class,
            Reports\VatRecapReport::class,
            Reports\TaxInvoiceListReport::class,
            Reports\WithholdingRecapReport::class,
            Reports\PphFinalUmkmRecapReport::class,
        ]));

        $this->app->bind(LoginResponseContract::class, LoginResponse::class);
    }

    public function boot(): void
    {
        // N+1 ketahuan saat pengembangan & test (Fase 12); di produksi relasi tetap dimuat diam-diam.
        Model::preventLazyLoading(! $this->app->isProduction());

        // PRD 16: semua tautan yang dibuat aplikasi memakai HTTPS di produksi.
        URL::forceHttps($this->app->isProduction());

        Gate::policy(Company::class, CompanyPolicy::class);
        Gate::policy(Branch::class, BranchPolicy::class);
        Gate::policy(Warehouse::class, WarehousePolicy::class);
        Gate::policy(CompanyMember::class, CompanyMemberPolicy::class);
        Gate::policy(Plan::class, PlanPolicy::class);
        Gate::policy(Subscription::class, SubscriptionPolicy::class);
        Gate::policy(Account::class, AccountPolicy::class);
        Gate::policy(Journal::class, JournalPolicy::class);
        Gate::policy(FiscalYear::class, FiscalYearPolicy::class);
        Gate::policy(Period::class, PeriodPolicy::class);
        Gate::policy(DocumentNumberFormat::class, DocumentNumberFormatPolicy::class);
        Gate::policy(Customer::class, CustomerPolicy::class);
        Gate::policy(Supplier::class, SupplierPolicy::class);
        Gate::policy(Unit::class, UnitPolicy::class);
        Gate::policy(ProductCategory::class, ProductCategoryPolicy::class);
        Gate::policy(Product::class, ProductPolicy::class);
        Gate::policy(CashBankAccount::class, CashBankAccountPolicy::class);
        Gate::policy(TaxRate::class, TaxRatePolicy::class);
        Gate::policy(StockAdjustment::class, StockDocumentPolicy::class);
        Gate::policy(StockTransfer::class, StockDocumentPolicy::class);
        Gate::policy(StockOpname::class, StockDocumentPolicy::class);
        Gate::policy(SalesInvoice::class, SalesDocumentPolicy::class);
        Gate::policy(SalesReturn::class, SalesDocumentPolicy::class);
        Gate::policy(Payment::class, SalesDocumentPolicy::class);
        Gate::policy(PurchaseInvoice::class, PurchaseDocumentPolicy::class);
        Gate::policy(PurchaseReturn::class, PurchaseDocumentPolicy::class);
        Gate::policy(SupplierPayment::class, PurchaseDocumentPolicy::class);
        Gate::policy(CashTransaction::class, CashDocumentPolicy::class);
        Gate::policy(CashIn::class, CashDocumentPolicy::class);
        Gate::policy(CashOut::class, CashDocumentPolicy::class);
        Gate::policy(CashTransfer::class, CashDocumentPolicy::class);
        Gate::policy(Activity::class, ActivityPolicy::class);
        Gate::policy(ImportBatch::class, ImportBatchPolicy::class);
        Gate::policy(BankStatement::class, BankStatementPolicy::class);
        Gate::policy(BankStatementLine::class, BankStatementPolicy::class);
        Gate::policy(BankImportProfile::class, BankImportProfilePolicy::class);
        Gate::policy(BankRule::class, BankRulePolicy::class);
        Gate::policy(BankReconciliation::class, BankRulePolicy::class);

        Gate::before(fn (?User $user, string $ability): ?bool => app(AccessGate::class)->before($user, $ability));

        // Cetak & unduh laporan (PRD 16): batas per user, atau per IP bila belum masuk.
        RateLimiter::for('report-files', function (Request $request): Limit {
            [$max, $decay] = ActionThrottle::limits('report_files');

            return Limit::perSecond($max, $decay)->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip()));
        });

        // Dasbor di-cache 5 menit; posting/void jurnal langsung membuat cache perusahaan usang (DESIGN 6.5).
        Journal::saved(function (Journal $journal): void {
            if (($journal->wasRecentlyCreated || $journal->wasChanged('status')) && in_array($journal->status, [JournalStatus::Posted, JournalStatus::Void], true)) {
                app(DashboardCache::class)->flush($journal->company_id);
            }
        });

        Event::listen(TenantSet::class, function (TenantSet $event): void {
            $tenant = $event->getTenant();

            if ($tenant instanceof Company) {
                app(CurrentCompany::class)->set($tenant);
            }
        });
    }
}
