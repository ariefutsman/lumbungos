<?php

declare(strict_types=1);

namespace App\Filament\Pages\Purchasing;

use App\Domain\Period\Services\PeriodService;
use App\Domain\Purchasing\Models\Supplier;
use App\Domain\Purchasing\Services\PayableService;
use App\Domain\Tenancy\Enums\Permission;
use App\Filament\Support\BranchOptions;
use App\Filament\Support\PurchaseOptions;
use App\Filament\Support\SalesDocumentLinks;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Relations\Relation;
use Livewire\Attributes\Url;
use Throwable;

/**
 * Kartu utang per supplier (PRD 7.7): mutasi akun utang usaha di buku besar dengan saldo berjalan, plus faktur terbuka.
 *
 * @property-read Schema $form
 */
class PayableCard extends Page
{
    protected static ?string $slug = 'kartu-utang';

    protected static ?int $navigationSort = 40;

    protected string $view = 'filament.pages.purchasing.payable-card';

    /** @var array<string, mixed> */
    public array $filters = [];

    #[Url]
    public ?string $supplier = null;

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
        return __('purchasing.card.title');
    }

    public function getTitle(): string
    {
        return __('purchasing.card.title');
    }

    public function mount(): void
    {
        $today = app(PeriodService::class)->today();

        $this->form->fill([
            'supplier_id' => filled($this->supplier) ? (int) $this->supplier : null,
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
                Select::make('supplier_id')
                    ->label(__('purchasing.fields.supplier'))
                    ->options(fn (): array => PurchaseOptions::suppliers(activeOnly: false))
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
        $supplier = filled($this->filters['supplier_id'] ?? null) ? Supplier::query()->withTrashed()->find((int) $this->filters['supplier_id']) : null;
        $branches = BranchOptions::scopeForReport($this->filters['branch_id'] ?? null);
        $payables = app(PayableService::class);

        return [
            'from' => $from,
            'until' => $until,
            'selectedSupplier' => $supplier,
            'result' => $supplier === null ? null : $payables->card($supplier, $from, $until, $branches),
            'open' => $supplier === null ? collect() : $payables->openInvoices($until, $branches, $supplier->id),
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
