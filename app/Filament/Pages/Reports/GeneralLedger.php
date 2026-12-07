<?php

declare(strict_types=1);

namespace App\Filament\Pages\Reports;

use App\Domain\Accounting\Enums\NormalBalance;
use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Services\LedgerService;
use App\Domain\Period\Services\PeriodService;
use App\Domain\Reporting\Reports\GeneralLedgerReport;
use App\Domain\Tenancy\Enums\Permission;
use App\Filament\Pages\Reports\Concerns\HasReportExports;
use App\Filament\Pages\Reports\Concerns\InteractsWithReportFilters;
use App\Filament\Resources\Journals\JournalResource;
use App\Filament\Support\BranchOptions;
use App\Support\Formatting\Rupiah;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Livewire\Attributes\Url;
use Throwable;

/**
 * Buku besar per akun (PRD 12.1): saldo awal, mutasi, saldo berjalan, saldo akhir; nomor jurnal menuju dokumen sumbernya.
 *
 * @property-read Schema $form
 */
class GeneralLedger extends Page
{
    use HasReportExports;
    use InteractsWithReportFilters;

    protected static ?string $slug = 'buku-besar';

    protected static ?int $navigationSort = 50;

    protected string $view = 'filament.pages.reports.general-ledger';

    public static function reportClass(): string
    {
        return GeneralLedgerReport::class;
    }

    public static function getNavigationGroup(): ?string
    {
        return __('app.navigation.accounting');
    }

    public static function getNavigationLabel(): string
    {
        return __('accounting.reports.general_ledger');
    }

    public function getTitle(): string
    {
        return __('accounting.reports.general_ledger');
    }

    /** Akun, cabang, dan tanggal akhir awal dari tautan halaman lain (mis. Saldo Kas & Bank). */
    #[Url(as: 'account')]
    public ?string $linkAccount = null;

    #[Url(as: 'branch')]
    public ?string $linkBranch = null;

    #[Url(as: 'until')]
    public ?string $linkUntil = null;

    public function mount(): void
    {
        $today = app(PeriodService::class)->today();
        $until = $today;

        try {
            $until = filled($this->linkUntil) ? CarbonImmutable::parse((string) $this->linkUntil)->startOfDay() : $today;
        } catch (Throwable) {
            $until = $today;
        }

        $this->form->fill([
            'account_id' => filled($this->linkAccount) ? (int) $this->linkAccount : null,
            'from' => $until->startOfMonth()->toDateString(),
            'until' => $until->toDateString(),
            'branch_id' => filled($this->linkBranch) ? (int) $this->linkBranch : null,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('filters')
            ->columns(4)
            ->components([
                Select::make('account_id')
                    ->label(__('accounting.reports.filters.account'))
                    ->options(fn (): array => Account::query()
                        ->where('is_header', false)
                        ->orderByRaw('code COLLATE "C"')
                        ->get()
                        ->mapWithKeys(fn (Account $account): array => [$account->id => $account->label()])
                        ->all())
                    ->searchable()
                    ->live(),
                DatePicker::make('from')->label(__('accounting.reports.filters.from'))->native(false)->displayFormat('d/m/Y')->live(),
                DatePicker::make('until')->label(__('accounting.reports.filters.until'))->native(false)->displayFormat('d/m/Y')->live(),
                Select::make('branch_id')
                    ->label(__('accounting.reports.filters.branch'))
                    ->options(fn (): array => BranchOptions::forCurrentUser(activeOnly: false))
                    ->placeholder(__('accounting.reports.all_branches'))
                    ->live()
                    ->native(false),
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $today = app(PeriodService::class)->today();
        $from = $this->filterDate('from', $today->startOfMonth());
        $until = $this->filterDate('until', $today);
        $accountId = $this->filters['account_id'] ?? null;
        $account = filled($accountId) ? Account::query()->find((int) $accountId) : null;

        return [
            'from' => $from,
            'until' => $until,
            'branchLabel' => $this->branchLabel(),
            'result' => $account === null || $account->is_header
                ? null
                : app(LedgerService::class)->ledger($account, $from, $until, $this->branchScope(), 50, $this->getPage()),
            'canOpenJournal' => auth()->user()?->can(Permission::JournalView->value) ?? false,
        ];
    }

    /**
     * Saldo ditampilkan menurut saldo normal akun: positif berarti saldo normal, negatif berarti berlawanan.
     */
    public function displayBalance(Account $account, Money $balance): string
    {
        return Rupiah::display($account->normal_balance === NormalBalance::Credit ? $balance->negated() : $balance);
    }

    public function journalUrl(int $journalId): string
    {
        return JournalResource::getUrl('view', ['record' => $journalId]);
    }
}
