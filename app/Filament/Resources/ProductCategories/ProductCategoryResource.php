<?php

declare(strict_types=1);

namespace App\Filament\Resources\ProductCategories;

use App\Domain\Inventory\Actions\DeleteProductCategoryAction;
use App\Domain\Inventory\Actions\SaveProductCategoryAction;
use App\Domain\Inventory\Models\ProductCategory;
use App\Filament\Resources\ProductCategories\Pages\ManageProductCategories;
use App\Filament\Support\AccountOverrideFields;
use App\Filament\Support\DomainAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ProductCategoryResource extends Resource
{
    protected static ?string $model = ProductCategory::class;

    protected static ?string $slug = 'kategori-produk';

    protected static ?int $navigationSort = 20;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getNavigationGroup(): ?string
    {
        return __('app.navigation.inventory');
    }

    public static function getModelLabel(): string
    {
        return __('master.category.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('master.category.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')
                ->label(__('master.category.fields.name'))
                ->required()
                ->maxLength(100)
                ->columnSpanFull(),
            Textarea::make('description')
                ->label(__('master.category.fields.description'))
                ->rows(2)
                ->columnSpanFull(),
            AccountOverrideFields::section()->collapsed(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->modifyQueryUsing(fn ($query) => $query->withCount('products'))
            ->columns([
                TextColumn::make('name')
                    ->label(__('master.category.fields.name'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('description')
                    ->label(__('master.category.fields.description'))
                    ->limit(60)
                    ->toggleable(),
                TextColumn::make('products_count')
                    ->label(__('master.category.fields.products_count'))
                    ->numeric()
                    ->alignEnd(),
            ])
            ->recordActions([
                EditAction::make()
                    ->using(fn (ProductCategory $record, array $data): ProductCategory => DomainAction::run(fn () => app(SaveProductCategoryAction::class)->execute($data, $record))),
                DeleteAction::make()
                    ->using(fn (ProductCategory $record): bool => DomainAction::run(function () use ($record): bool {
                        app(DeleteProductCategoryAction::class)->execute($record);

                        return true;
                    })),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageProductCategories::route('/'),
        ];
    }
}
