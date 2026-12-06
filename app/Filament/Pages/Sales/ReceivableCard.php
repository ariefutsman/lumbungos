<?php

declare(strict_types=1);

namespace App\Filament\Pages\Sales;

use App\Domain\Period\Services\PeriodService;
use App\Domain\Sales\Models\Customer;
use App\Domain\Sales\Services\ReceivableService;
use App\Domain\Tenancy\Enums\Permission;
use App\Filament\Support\BranchOptions;
use App\Filament\Support\SalesDocumentLinks;
use App\Filament\Support\SalesOptions;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Relations\Relation;
use Livewire\Attributes\Url;
use Throwable;

/**
 * Kartu piutang per pelanggan (PRD 7.7): mutasi akun piutang di buku besar dengan saldo berjalan, plus faktur terbuka.
 *
 * @property-read Schema $form
 */
class ReceivableCard extends Page
{
    protected static ?string $slug = 'kartu-piutang';

    protected static ?int $navigationSort = 40;

    protected string $view = 'filament.pages.sales.receivable-card';

    /** @var array<string, mixed> */
    public array $filters = [];

    #[Url]
    public ?string $customer = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->can(Permission::SalesView->value) ?? false;
    }

    public static function getNavigationGroup(): ?string
    {
        return __('app.navigation.sales');
    }

    public static function getNavigationLabel(): string
    {
        return __('sales.card.title');
    }

    public function getTitle(): string
    {
        return __('sales.card.title');
    }

    public function mount(): void
    {
        $today = app(PeriodService::class)->today();

        $this->form->fill([
            'customer_id' => filled($this->customer) ? (int) $this->customer : null,
            'branch_id' => null,
            'from' => $today->startOfMonth()->toDateString(),
            'until' => $today->toDateString(),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('filters')
            ->columns(4)
            ->components([
                Select::make('customer_id')
                    ->label(__('sales.fields.customer'))
                    ->options(fn (): array => SalesOptions::customers(activeOnly: false))
                    ->searchable()
                    ->live(),
                Select::make('branch_id')
                    ->label(__('sales.fields.branch'))
                    ->options(fn (): array => BranchOptions::forCurrentUser(activeOnly: false))
                    ->placeholder(__('sales.fields.all_branches'))
                    ->live()
                    ->native(false),
                DatePicker::make('from')->label(__('sales.fields.from'))->native(false)->displayFormat('d/m/Y')->live(),
                DatePicker::make('until')->label(__('sales.fields.until'))->native(false)->displayFormat('d/m/Y')->live(),
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $today = app(PeriodService::class)->today();
        $from = $this->date('from', $today->startOfMonth());
        $until = $this->date('until', $today);
        $customer = filled($this->filters['customer_id'] ?? null) ? Customer::query()->withTrashed()->find((int) $this->filters['customer_id']) : null;
        $branches = BranchOptions::scopeForReport($this->filters['branch_id'] ?? null);
        $receivables = app(ReceivableService::class);

        return [
            'from' => $from,
            'until' => $until,
            'selectedCustomer' => $customer,
            'result' => $customer === null ? null : $receivables->card($customer, $from, $until, $branches),
            'open' => $customer === null ? collect() : $receivables->openInvoices($until, $branches, $customer->id),
        ];
    }

    public function sourceUrl(object $row): ?string
    {
        if (blank($row->source_type ?? null)) {
            return null;
        }

        $class = Relation::getMorphedModel((string) $row->source_type) ?? (string) $row->source_type;

        return class_exists($class) ? SalesDocumentLinks::url($class::query()->find($row->source_id)) : null;
    }

    private function date(string $key, CarbonImmutable $default): CarbonImmutable
    {
        $value = $this->filters[$key] ?? null;

        try {
            return is_string($value) && $value !== '' ? CarbonImmutable::parse($value)->startOfDay() : $default;
        } catch (Throwable) {
            return $default;
        }
    }
}
