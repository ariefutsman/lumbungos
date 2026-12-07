<?php

declare(strict_types=1);

namespace App\Filament\Pages\Inventory;

use App\Domain\Inventory\Models\StockAdjustment;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Inventory\Models\StockOpname;
use App\Domain\Inventory\Models\StockTransfer;
use App\Domain\Inventory\Services\StockCardService;
use App\Domain\Period\Services\PeriodService;
use App\Domain\Reporting\Reports\StockCardReport;
use App\Domain\Tenancy\Enums\Permission;
use App\Domain\Tenancy\Models\Warehouse;
use App\Filament\Pages\Reports\Concerns\HasReportExports;
use App\Filament\Resources\OpeningStocks\OpeningStockResource;
use App\Filament\Resources\StockAdjustments\StockAdjustmentResource;
use App\Filament\Resources\StockOpnames\StockOpnameResource;
use App\Filament\Resources\StockTransfers\StockTransferResource;
use App\Filament\Support\InventoryOptions;
use App\Filament\Support\SalesDocumentLinks;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Livewire\Attributes\Url;
use Livewire\WithPagination;
use Throwable;

/**
 * Kartu stok (PRD 7.6, D-052): mutasi satu produk di satu gudang dengan saldo berjalan; nomor dokumen menuju dokumennya.
 *
 * @property-read Schema $form
 */
class StockCard extends Page
{
    use HasReportExports;
    use WithPagination;

    protected static ?string $slug = 'kartu-stok';

    protected static ?int $navigationSort = 41;

    protected string $view = 'filament.pages.inventory.stock-card';

    /** @var array<string, mixed> */
    public array $filters = [];

    #[Url]
    public ?string $product = null;

    #[Url]
    public ?string $warehouse = null;

    public static function reportClass(): string
    {
        return StockCardReport::class;
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can(Permission::InventoryView->value) ?? false;
    }

    public static function getNavigationGroup(): ?string
    {
        return __('app.navigation.inventory');
    }

    public static function getNavigationLabel(): string
    {
        return __('inventory.card.title');
    }

    public function getTitle(): string
    {
        return __('inventory.card.title');
    }

    public function mount(): void
    {
        $today = app(PeriodService::class)->today();

        $this->form->fill([
            'product_id' => filled($this->product) ? (int) $this->product : null,
            'warehouse_id' => filled($this->warehouse) ? (int) $this->warehouse : InventoryOptions::defaultWarehouse(),
            'from' => $today->startOfMonth()->toDateString(),
            'until' => $today->toDateString(),
        ]);
    }

    public function updatedFilters(): void
    {
        $this->resetPage();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('filters')
            ->columns(4)
            ->components([
                Select::make('product_id')
                    ->label(__('inventory.fields.product'))
                    ->options(fn (): array => InventoryOptions::products(activeOnly: false))
                    ->searchable()
                    ->live(),
                Select::make('warehouse_id')
                    ->label(__('inventory.fields.warehouse'))
                    ->options(fn (): array => InventoryOptions::warehouses(activeOnly: false))
                    ->live()
                    ->native(false),
                DatePicker::make('from')->label(__('accounting.reports.filters.from'))->native(false)->displayFormat('d/m/Y')->live(),
                DatePicker::make('until')->label(__('accounting.reports.filters.until'))->native(false)->displayFormat('d/m/Y')->live(),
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
        $productId = (int) ($this->filters['product_id'] ?? 0);
        $warehouseId = (int) ($this->filters['warehouse_id'] ?? 0);

        // Gudang harus termasuk cabang yang boleh diakses user.
        $allowed = $warehouseId > 0 && array_key_exists($warehouseId, InventoryOptions::warehouses(activeOnly: false));

        return [
            'from' => $from,
            'until' => $until,
            'warehouseName' => $allowed ? Warehouse::query()->withTrashed()->whereKey($warehouseId)->value('name') : null,
            'result' => $productId > 0 && $allowed
                ? app(StockCardService::class)->card($productId, $warehouseId, $from, $until, 50, $this->getPage())
                : null,
        ];
    }

    public function sourceNumber(StockMovement $movement): string
    {
        return (string) ($movement->source?->getAttribute('number') ?? '–');
    }

    public function sourceUrl(StockMovement $movement): ?string
    {
        $source = $movement->source;
        /** @var User $user */
        $user = auth()->user();

        if ($source === null || ! $user->can('view', $source)) {
            return null;
        }

        return match (true) {
            $source instanceof StockAdjustment => ($source->kind->value === 'opening' ? OpeningStockResource::class : StockAdjustmentResource::class)::getUrl('view', ['record' => $source]),
            $source instanceof StockTransfer => StockTransferResource::getUrl('view', ['record' => $source]),
            $source instanceof StockOpname => StockOpnameResource::getUrl('view', ['record' => $source]),
            default => SalesDocumentLinks::url($source),
        };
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
