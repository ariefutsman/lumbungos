<?php

declare(strict_types=1);

namespace App\Filament\Pages\Inventory;

use App\Domain\Inventory\Models\StockBalance;
use App\Domain\Reporting\Reports\StockBalancesReport;
use App\Domain\Tenancy\Enums\Permission;
use App\Domain\Tenancy\Services\BranchAccess;
use App\Filament\Pages\Reports\Concerns\HasReportExports;
use App\Filament\Support\InventoryOptions;
use App\Filament\Support\MoneyColumn;
use App\Models\User;
use App\Support\Quantity\Decimal;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Saldo stok per produk-gudang (PRD 7.6, D-052): qty, biaya rata-rata, nilai. Ekspor menyusul di Fase 11.
 */
class StockBalances extends Page implements HasTable
{
    use HasReportExports;
    use InteractsWithTable;

    protected static ?string $slug = 'saldo-stok';

    protected static ?int $navigationSort = 40;

    protected string $view = 'filament.pages.inventory.stock-balances';

    public static function reportClass(): string
    {
        return StockBalancesReport::class;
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
        return __('inventory.balances.title');
    }

    public function getTitle(): string
    {
        return __('inventory.balances.title');
    }

    /**
     * @return array<string, mixed>
     */
    protected function reportFilterValues(): array
    {
        return [
            'warehouse_id' => $this->tableFilters['warehouse_id']['value'] ?? null,
            'below_minimum' => (bool) ($this->tableFilters['below_minimum']['isActive'] ?? false),
        ];
    }

    public function table(Table $table): Table
    {
        /** @var User $user */
        $user = auth()->user();
        $branches = app(BranchAccess::class)->branchIdsFor($user);

        return $table
            ->query(fn (): Builder => StockBalance::query()
                ->with(['product.baseUnit', 'warehouse'])
                ->join('products', 'products.id', '=', 'stock_balances.product_id')
                ->select('stock_balances.*')
                ->when($branches !== null, fn (Builder $query) => $query->whereHas('warehouse', fn (Builder $inner) => $inner->whereIn('branch_id', $branches)))
                ->where(fn (Builder $query) => $query->where('stock_balances.qty', '!=', 0)->orWhere('stock_balances.value', '!=', 0)))
            ->defaultSort('products.sku')
            ->columns([
                TextColumn::make('product.sku')
                    ->label(__('inventory.fields.sku'))
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderBy('products.sku', $direction))
                    ->searchable(query: fn (Builder $query, string $search) => $query->where(fn (Builder $inner) => $inner
                        ->where('products.sku', 'ilike', "%{$search}%")
                        ->orWhere('products.name', 'ilike', "%{$search}%"))),
                TextColumn::make('product.name')
                    ->label(__('inventory.fields.product')),
                TextColumn::make('warehouse.name')
                    ->label(__('inventory.fields.warehouse')),
                TextColumn::make('qty')
                    ->label(__('inventory.fields.quantity'))
                    ->formatStateUsing(fn (StockBalance $record): string => Decimal::display((string) $record->qty).' '.$record->product?->baseUnit?->code)
                    ->color(fn (StockBalance $record): ?string => Decimal::of((string) $record->qty)->isLessThan(Decimal::of((string) ($record->product?->min_stock ?? '0'))) ? 'danger' : null)
                    ->alignEnd(),
                TextColumn::make('avg_cost')
                    ->label(__('inventory.fields.average_cost'))
                    ->formatStateUsing(fn (StockBalance $record): string => 'Rp '.Decimal::display((string) $record->avg_cost, 2))
                    ->alignEnd(),
                MoneyColumn::make('value')
                    ->label(__('inventory.fields.value')),
            ])
            ->filters([
                SelectFilter::make('warehouse_id')
                    ->label(__('inventory.fields.warehouse'))
                    ->options(fn (): array => InventoryOptions::warehouses(activeOnly: false)),
                Filter::make('below_minimum')
                    ->label(__('inventory.balances.below_minimum'))
                    ->toggle()
                    ->query(fn (Builder $query): Builder => $query->whereColumn('stock_balances.qty', '<', 'products.min_stock')),
            ])
            ->recordActions([
                Action::make('card')
                    ->label(__('inventory.card.title'))
                    ->icon('heroicon-o-queue-list')
                    ->url(fn (StockBalance $record): string => StockCard::getUrl(['product' => $record->product_id, 'warehouse' => $record->warehouse_id])),
            ])
            ->emptyStateHeading(__('inventory.balances.empty'));
    }
}
