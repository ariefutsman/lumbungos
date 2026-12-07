<?php

declare(strict_types=1);

namespace App\Filament\Pages\Purchasing;

use App\Domain\Period\Services\PeriodService;
use App\Domain\Purchasing\Services\PayableService;
use App\Domain\Reporting\Reports\PayableAgingReport;
use App\Domain\Sales\Services\ReceivableService;
use App\Domain\Tenancy\Enums\Permission;
use App\Filament\Pages\Reports\Concerns\HasReportExports;
use App\Filament\Support\BranchOptions;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Throwable;

/**
 * Umur utang per supplier (PRD 7.7): belum jatuh tempo, 1–30, 31–60, 61–90, > 90 hari, per tanggal tertentu.
 *
 * @property-read Schema $form
 */
class PayableAging extends Page
{
    use HasReportExports;

    protected static ?string $slug = 'umur-utang';

    protected static ?int $navigationSort = 41;

    protected string $view = 'filament.pages.purchasing.payable-aging';

    /** @var array<string, mixed> */
    public array $filters = [];

    public static function reportClass(): string
    {
        return PayableAgingReport::class;
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can(Permission::PurchaseView->value) ?? false;
    }

    public static function getNavigationGroup(): ?string
    {
        return __('app.navigation.purchasing');
    }

    public static function getNavigationLabel(): string
    {
        return __('purchasing.aging_report.title');
    }

    public function getTitle(): string
    {
        return __('purchasing.aging_report.title');
    }

    public function mount(): void
    {
        $this->form->fill([
            'as_of' => app(PeriodService::class)->today()->toDateString(),
            'branch_id' => null,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('filters')
            ->columns(4)
            ->components([
                DatePicker::make('as_of')->label(__('sales.fields.as_of'))->native(false)->displayFormat('d/m/Y')->live(),
                Select::make('branch_id')
                    ->label(__('sales.fields.branch'))
                    ->options(fn (): array => BranchOptions::forCurrentUser(activeOnly: false))
                    ->placeholder(__('sales.fields.all_branches'))
                    ->live()
                    ->native(false),
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $asOf = $this->asOf();
        $rows = app(PayableService::class)->aging($asOf, BranchOptions::scopeForReport($this->filters['branch_id'] ?? null));
        $totals = [];

        foreach (ReceivableService::AGING_BUCKETS as $bucket) {
            $totals[$bucket] = Money::sum($rows->map(fn (array $row): Money => $row['buckets'][$bucket])->all());
        }

        return [
            'asOf' => $asOf,
            'buckets' => ReceivableService::AGING_BUCKETS,
            'rows' => $rows,
            'totals' => $totals,
            'grandTotal' => Money::sum($totals),
        ];
    }

    public function cardUrl(?int $supplierId): ?string
    {
        return $supplierId === null ? null : PayableCard::getUrl(['supplier' => $supplierId]);
    }

    private function asOf(): CarbonImmutable
    {
        $value = $this->filters['as_of'] ?? null;

        try {
            return is_string($value) && $value !== '' ? CarbonImmutable::parse($value)->startOfDay() : app(PeriodService::class)->today();
        } catch (Throwable) {
            return app(PeriodService::class)->today();
        }
    }
}
