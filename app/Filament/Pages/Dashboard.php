<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Domain\Reporting\Services\DashboardService;
use App\Domain\Tenancy\Enums\Permission;
use App\Domain\Tenancy\Services\CurrentCompany;
use App\Filament\Resources\CashIns\CashInResource;
use App\Filament\Resources\CashOuts\CashOutResource;
use App\Filament\Resources\CashTransfers\CashTransferResource;
use App\Filament\Resources\Journals\JournalResource;
use App\Filament\Resources\PurchaseInvoices\PurchaseInvoiceResource;
use App\Filament\Resources\SalesInvoices\SalesInvoiceResource;
use App\Filament\Support\BranchOptions;
use App\Filament\Widgets\Dashboard as Widgets;
use App\Models\User;
use App\Support\Formatting\TanggalIndonesia;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Throwable;

/**
 * Dasbor (PRD 12.3, DESIGN 6): filter cabang & bulan disimpan di session, menu "+ Transaksi baru",
 * kartu ringkasan, grafik, daftar jatuh tempo & stok minimum. Kasir mendapat dasbor sendiri (DESIGN 6.6).
 */
class Dashboard extends BaseDashboard
{
    use HasFiltersForm;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static ?int $navigationSort = 1;

    public static function getNavigationLabel(): string
    {
        return __('app.navigation.dashboard');
    }

    public function getTitle(): string
    {
        return __('app.navigation.dashboard');
    }

    public function getSubheading(): ?string
    {
        $company = app(CurrentCompany::class)->get()?->name ?? '';

        return __('reports.dashboard.company_period', ['company' => $company, 'period' => TanggalIndonesia::period($this->selectedMonth())]);
    }

    public function getColumns(): int|array
    {
        return ['default' => 1, 'lg' => 2];
    }

    public function getWidgets(): array
    {
        return [
            Widgets\SummaryStats::class,
            Widgets\SalesChart::class,
            Widgets\DueInvoices::class,
            Widgets\IncomeExpenseChart::class,
            Widgets\LowStock::class,
            Widgets\CashierStats::class,
            Widgets\CashierRecent::class,
        ];
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema
            ->columns(['default' => 1, 'sm' => 2, 'lg' => 4])
            ->components([
                Select::make('branch_id')
                    ->label(__('reports.dashboard.filters.branch'))
                    ->options(fn (): array => BranchOptions::forCurrentUser(activeOnly: false))
                    ->placeholder(__('accounting.reports.all_branches'))
                    ->native(false),
                Select::make('month')
                    ->label(__('reports.dashboard.filters.period'))
                    ->options(fn (): array => $this->monthOptions())
                    ->selectablePlaceholder(false)
                    ->default(fn (): string => app(DashboardService::class)->today()->format('Y-m'))
                    ->native(false),
            ])
            ->hidden(fn (): bool => ! $this->isManager());
    }

    protected function getHeaderActions(): array
    {
        $items = [
            [SalesInvoiceResource::class, 'sales_invoice'],
            [PurchaseInvoiceResource::class, 'purchase_invoice'],
            [CashInResource::class, 'cash_in'],
            [CashOutResource::class, 'cash_out'],
            [CashTransferResource::class, 'cash_transfer'],
            [JournalResource::class, 'journal'],
        ];

        return [
            ActionGroup::make(array_map(
                /** @param array{0: class-string<resource>, 1: string} $item */
                fn (array $item): Action => Action::make('new_'.$item[1])
                    ->label(__('reports.dashboard.new.'.$item[1]))
                    ->url(fn (): string => $item[0]::getUrl('create'))
                    ->visible(fn (): bool => $item[0]::canCreate()),
                $items,
            ))
                ->label(__('reports.dashboard.new_transaction'))
                ->icon(Heroicon::OutlinedPlus)
                ->button()
                ->visible(fn (): bool => $this->isManager()),
        ];
    }

    private function isManager(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->can(Permission::ReportFinancialView->value);
    }

    private function selectedMonth(): CarbonImmutable
    {
        $value = $this->filters['month'] ?? null;

        try {
            return is_string($value) && preg_match('/^\d{4}-\d{2}$/', $value) === 1
                ? CarbonImmutable::parse($value.'-01')
                : app(DashboardService::class)->today()->startOfMonth();
        } catch (Throwable) {
            return app(DashboardService::class)->today()->startOfMonth();
        }
    }

    /**
     * @return array<string, string>
     */
    private function monthOptions(): array
    {
        $month = app(DashboardService::class)->today()->startOfMonth();
        $options = [];

        for ($i = 0; $i < 24; $i++) {
            $options[$month->format('Y-m')] = TanggalIndonesia::period($month);
            $month = $month->subMonthNoOverflow();
        }

        return $options;
    }
}
