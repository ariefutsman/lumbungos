<?php

declare(strict_types=1);

namespace App\Filament\Resources\Products\Tables;

use App\Domain\Inventory\Actions\DeleteProductAction;
use App\Domain\Inventory\Enums\ProductType;
use App\Domain\Inventory\Models\Product;
use App\Domain\Inventory\Models\ProductCategory;
use App\Filament\Support\DomainAction;
use App\Filament\Support\MoneyColumn;
use App\Filament\Support\QuantityInput;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class ProductsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('sku')
            ->modifyQueryUsing(fn ($query) => $query->with(['category', 'baseUnit']))
            ->columns([
                TextColumn::make('sku')
                    ->label(__('master.product.fields.sku'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('name')
                    ->label(__('master.product.fields.name'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('type')
                    ->label(__('master.product.fields.type'))
                    ->formatStateUsing(fn (ProductType $state): string => $state->label())
                    ->badge()
                    ->color('gray'),
                TextColumn::make('category.name')
                    ->label(__('master.product.fields.category'))
                    ->toggleable(),
                TextColumn::make('baseUnit.code')
                    ->label(__('master.product.fields.base_unit')),
                MoneyColumn::make('sale_price')
                    ->label(__('master.product.fields.sale_price')),
                MoneyColumn::make('last_purchase_price')
                    ->label(__('master.product.fields.last_purchase_price'))
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('min_stock')
                    ->label(__('master.product.fields.min_stock'))
                    ->formatStateUsing(fn (Product $record, string $state): string => $record->type->tracksStock() ? QuantityInput::trim($state) : '')
                    ->alignEnd()
                    ->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('is_vat_applicable')
                    ->label(__('master.product.fields.is_vat_applicable'))
                    ->boolean()
                    ->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('is_active')
                    ->label(__('master.product.fields.is_active'))
                    ->boolean(),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->label(__('master.product.fields.type'))
                    ->options(ProductType::options()),
                SelectFilter::make('category_id')
                    ->label(__('master.product.fields.category'))
                    ->options(fn (): array => ProductCategory::query()->orderBy('name')->pluck('name', 'id')->all()),
                TernaryFilter::make('is_active')
                    ->label(__('master.product.fields.is_active')),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->using(fn (Product $record): bool => DomainAction::run(function () use ($record): bool {
                        app(DeleteProductAction::class)->execute($record);

                        return true;
                    })),
            ]);
    }
}
