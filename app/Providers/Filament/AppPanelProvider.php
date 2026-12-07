<?php

declare(strict_types=1);

namespace App\Providers\Filament;

use App\Domain\Tenancy\Models\Company;
use App\Filament\Pages;
use App\Filament\Pages\Accounting\AccountMappings;
use App\Filament\Pages\Accounting\ClosingPage;
use App\Filament\Pages\Accounting\OpeningBalances;
use App\Filament\Pages\Auth\Register;
use App\Filament\Pages\CashBank\BankReconciliationPage;
use App\Filament\Pages\CashBank\CashBalances;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\Help;
use App\Filament\Pages\Inventory\InventorySettings;
use App\Filament\Pages\Inventory\StockBalances;
use App\Filament\Pages\Inventory\StockCard;
use App\Filament\Pages\Purchasing\PayableAging;
use App\Filament\Pages\Purchasing\PayableCard;
use App\Filament\Pages\Reports\GeneralJournal;
use App\Filament\Pages\Reports\GeneralLedger;
use App\Filament\Pages\Reports\TrialBalance;
use App\Filament\Pages\Sales\ReceivableAging;
use App\Filament\Pages\Sales\ReceivableCard;
use App\Filament\Pages\Sales\SalesSettings;
use App\Filament\Pages\Settings\ImportData;
use App\Filament\Pages\Tax\TaxSettings;
use App\Filament\Pages\Tenancy\EditCompanyProfile;
use App\Filament\Pages\Tenancy\RegisterCompany;
use App\Filament\PanelStyling;
use App\Http\Controllers\CompanyPickerController;
use App\Http\Controllers\Reports\ReportFileController;
use App\Http\Middleware\EnsureCompanyIsActive;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * Panel aplikasi perusahaan: /app/{company:slug} (PRD 4).
 */
class AppPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return PanelStyling::apply($panel)
            ->default()
            ->id('app')
            ->path('app')
            ->tenant(Company::class, slugAttribute: 'slug')
            ->tenantRegistration(RegisterCompany::class)
            ->tenantProfile(EditCompanyProfile::class)
            ->tenantMiddleware([
                EnsureCompanyIsActive::class,
            ], isPersistent: true)
            ->databaseNotifications()
            ->registration(Register::class)
            ->passwordReset()
            ->profile(isSimple: false)
            // 2FA opsional lewat aplikasi authenticator, diaktifkan user di halaman profil (PRD 16).
            ->multiFactorAuthentication([
                AppAuthentication::make()
                    ->brandName('LumbungOS')
                    ->recoverable(),
            ])
            ->authenticatedRoutes(function (): void {
                Route::get('pilih-perusahaan', CompanyPickerController::class)->name('company-picker');
            })
            ->authenticatedTenantRoutes(function (): void {
                Route::middleware('throttle:report-files')->group(function (): void {
                    Route::get('laporan/cetak/{report}', [ReportFileController::class, 'print'])->name('reports.print');
                    Route::get('laporan/unduh', [ReportFileController::class, 'download'])->name('reports.download');
                });
            })
            ->renderHook(
                PanelsRenderHook::CONTENT_START,
                fn (): View => view('filament.partials.read-only-banner'),
            )
            ->navigationGroups([
                NavigationGroup::make(fn (): string => __('app.navigation.sales'))->icon(Heroicon::OutlinedArrowTrendingUp),
                NavigationGroup::make(fn (): string => __('app.navigation.purchasing'))->icon(Heroicon::OutlinedShoppingCart),
                NavigationGroup::make(fn (): string => __('app.navigation.cash_bank'))->icon(Heroicon::OutlinedBuildingLibrary),
                NavigationGroup::make(fn (): string => __('app.navigation.inventory'))->icon(Heroicon::OutlinedCube),
                NavigationGroup::make(fn (): string => __('app.navigation.accounting'))->icon(Heroicon::OutlinedBookOpen),
                NavigationGroup::make(fn (): string => __('app.navigation.reports'))->icon(Heroicon::OutlinedDocumentText),
                NavigationGroup::make(fn (): string => __('app.navigation.tax'))->icon(Heroicon::OutlinedReceiptPercent),
                NavigationGroup::make(fn (): string => __('app.navigation.settings'))->icon(Heroicon::OutlinedCog6Tooth),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->pages([
                Dashboard::class,
                Help::class,
                AccountMappings::class,
                OpeningBalances::class,
                GeneralLedger::class,
                GeneralJournal::class,
                TrialBalance::class,
                TaxSettings::class,
                StockBalances::class,
                StockCard::class,
                InventorySettings::class,
                ReceivableCard::class,
                ReceivableAging::class,
                PayableCard::class,
                PayableAging::class,
                CashBalances::class,
                BankReconciliationPage::class,
                ClosingPage::class,
                ImportData::class,
                SalesSettings::class,
                Pages\Reports\IncomeStatement::class,
                Pages\Reports\BalanceSheet::class,
                Pages\Reports\CashFlow::class,
                Pages\Reports\EquityChanges::class,
                Pages\Reports\SalesReportPage::class,
                Pages\Reports\PurchaseReportPage::class,
                Pages\Reports\InventoryValue::class,
                Pages\Reports\BelowMinimumStock::class,
                Pages\Reports\StockMovement::class,
                Pages\Reports\DailyCash::class,
                Pages\Tax\VatRecap::class,
                Pages\Tax\TaxInvoiceList::class,
                Pages\Tax\WithholdingRecap::class,
                Pages\Tax\PphFinalUmkmRecap::class,
            ])
            ->widgets([
                AccountWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
