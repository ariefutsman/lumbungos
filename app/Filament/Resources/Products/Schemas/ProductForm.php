<?php

declare(strict_types=1);

namespace App\Filament\Resources\Products\Schemas;

use App\Domain\Inventory\Enums\ProductType;
use App\Domain\Inventory\Models\Product;
use App\Domain\Inventory\Models\ProductCategory;
use App\Domain\Inventory\Models\Unit;
use App\Filament\Support\AccountOverrideFields;
use App\Filament\Support\MoneyInput;
use App\Filament\Support\QuantityInput;
use App\Filament\Support\UniqueCompanyCode;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;

class ProductForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('master.product.sections.general'))
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('sku')
                            ->label(__('master.product.fields.sku'))
                            ->helperText(__('master.product.sku_help'))
                            ->required()
                            ->maxLength(50)
                            ->dehydrateStateUsing(fn (?string $state): ?string => $state === null ? null : mb_strtoupper(trim($state)))
                            ->rule(fn (?Model $record): UniqueCompanyCode => new UniqueCompanyCode(Product::class, $record, 'sku')),
                        TextInput::make('name')
                            ->label(__('master.product.fields.name'))
                            ->required()
                            ->maxLength(200),
                        Select::make('type')
                            ->label(__('master.product.fields.type'))
                            ->options(ProductType::options())
                            ->default(ProductType::Stock->value)
                            ->required()
                            ->live()
                            ->native(false),
                        Select::make('category_id')
                            ->label(__('master.product.fields.category'))
                            ->options(fn (): array => ProductCategory::query()->orderBy('name')->pluck('name', 'id')->all())
                            ->searchable(),
                        Select::make('base_unit_id')
                            ->label(__('master.product.fields.base_unit'))
                            ->options(fn (): array => self::unitOptions())
                            ->required()
                            ->live()
                            ->searchable(),
                        Toggle::make('is_active')
                            ->label(__('master.product.fields.is_active'))
                            ->default(true)
                            ->inline(false),
                        Textarea::make('description')
                            ->label(__('master.product.fields.description'))
                            ->rows(2)
                            ->columnSpanFull(),
                    ]),
                Section::make(__('master.product.sections.pricing'))
                    ->description(__('master.product.price_help'))
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        MoneyInput::make('sale_price')
                            ->label(__('master.product.fields.sale_price'))
                            ->default('0'),
                        MoneyInput::make('last_purchase_price')
                            ->label(__('master.product.fields.last_purchase_price'))
                            ->helperText(__('master.product.last_purchase_price_help'))
                            ->default('0'),
                        Toggle::make('is_vat_applicable')
                            ->label(__('master.product.fields.is_vat_applicable'))
                            ->default(true),
                        QuantityInput::make('min_stock')
                            ->label(__('master.product.fields.min_stock'))
                            ->helperText(__('master.product.min_stock_help'))
                            ->default('0')
                            ->visible(fn (Get $get): bool => $get('type') === ProductType::Stock->value),
                    ]),
                Section::make(__('master.product.sections.units'))
                    ->description(__('master.product.units_help'))
                    ->columnSpanFull()
                    ->schema([
                        Repeater::make('conversions')
                            ->hiddenLabel()
                            ->table([
                                TableColumn::make(__('master.product.fields.unit')),
                                TableColumn::make(__('master.product.fields.ratio'))->width('220px'),
                            ])
                            ->schema([
                                Select::make('unit_id')
                                    ->label(__('master.product.fields.unit'))
                                    ->options(fn (Get $get): array => array_diff_key(self::unitOptions(), [(int) $get('../../base_unit_id') => true]))
                                    ->required()
                                    ->distinct()
                                    ->searchable(),
                                QuantityInput::make('ratio')
                                    ->label(__('master.product.fields.ratio'))
                                    ->required()
                                    ->suffix(fn (Get $get): ?string => Unit::query()->find((int) $get('../../base_unit_id'))?->code),
                            ])
                            ->defaultItems(0)
                            ->addActionLabel(__('master.product.fields.conversions')),
                    ]),
                AccountOverrideFields::section()->collapsed(),
            ]);
    }

    /**
     * @return array<int, string>
     */
    private static function unitOptions(): array
    {
        return Unit::query()
            ->active()
            ->orderBy('code')
            ->get()
            ->mapWithKeys(fn (Unit $unit): array => [$unit->id => $unit->label()])
            ->all();
    }
}
