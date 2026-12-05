<?php

declare(strict_types=1);

namespace App\Filament\Resources\StockAdjustments\Schemas;

use App\Domain\Inventory\Enums\StockAdjustmentKind;
use App\Domain\Inventory\Enums\StockDirection;
use App\Domain\Period\Services\PeriodService;
use App\Filament\Support\CostInput;
use App\Filament\Support\InventoryOptions;
use App\Filament\Support\QuantityInput;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;

/**
 * Form penyesuaian stok & saldo awal stok. Biaya per satuan yang dipilih; kosong = biaya rata-rata (D-048).
 */
class StockAdjustmentForm
{
    public static function configure(Schema $schema, StockAdjustmentKind $kind): Schema
    {
        $opening = $kind === StockAdjustmentKind::Opening;

        return $schema
            ->components([
                Section::make()
                    ->columns(2)
                    ->columnSpanFull()
                    ->description(__('inventory.'.$kind->value.'.help'))
                    ->schema([
                        DatePicker::make('date')
                            ->label(__('inventory.fields.date'))
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->default(fn (): string => app(PeriodService::class)->today()->toDateString())
                            ->required(),
                        Select::make('warehouse_id')
                            ->label(__('inventory.fields.warehouse'))
                            ->options(fn (): array => InventoryOptions::warehouses())
                            ->default(fn (): ?int => InventoryOptions::defaultWarehouse())
                            ->required()
                            ->native(false),
                        Textarea::make('notes')
                            ->label(__('inventory.fields.notes'))
                            ->rows(2)
                            ->maxLength(1000)
                            ->columnSpanFull(),
                    ]),
                Section::make(__('inventory.fields.lines'))
                    ->columnSpanFull()
                    ->schema([
                        Repeater::make('lines')
                            ->hiddenLabel()
                            ->table(array_values(array_filter([
                                TableColumn::make(__('inventory.fields.product'))->markAsRequired()->width('28%'),
                                TableColumn::make(__('inventory.fields.unit'))->markAsRequired()->width('12%'),
                                $opening ? null : TableColumn::make(__('inventory.fields.direction'))->markAsRequired()->width('13%'),
                                TableColumn::make(__('inventory.fields.quantity'))->markAsRequired()->alignment(Alignment::End)->width('12%'),
                                TableColumn::make(__('inventory.fields.unit_cost'))->alignment(Alignment::End)->width('14%'),
                                TableColumn::make(__('inventory.fields.line_notes')),
                            ])))
                            ->schema(array_values(array_filter([
                                Select::make('product_id')
                                    ->label(__('inventory.fields.product'))
                                    ->options(fn (): array => InventoryOptions::products())
                                    ->searchable()
                                    ->required()
                                    ->live()
                                    ->afterStateUpdated(fn (Set $set, mixed $state) => $set('unit_id', InventoryOptions::baseUnit($state))),
                                Select::make('unit_id')
                                    ->label(__('inventory.fields.unit'))
                                    ->options(fn (Get $get): array => InventoryOptions::units($get('product_id')))
                                    ->placeholder('–')
                                    ->required()
                                    ->native(false),
                                $opening ? null : Select::make('direction')
                                    ->label(__('inventory.fields.direction'))
                                    ->options(StockDirection::options())
                                    ->default(StockDirection::In->value)
                                    ->selectablePlaceholder(false)
                                    ->required()
                                    ->live()
                                    ->native(false),
                                QuantityInput::make('quantity')
                                    ->label(__('inventory.fields.quantity'))
                                    ->required()
                                    ->extraInputAttributes(['class' => 'lumbung-money']),
                                CostInput::make('unit_cost')
                                    ->label(__('inventory.fields.unit_cost'))
                                    ->placeholder($opening ? null : __('inventory.fields.average_short'))
                                    ->required($opening)
                                    ->disabled(fn (Get $get): bool => ! $opening && $get('direction') === StockDirection::Out->value)
                                    ->extraInputAttributes(['class' => 'lumbung-money']),
                                TextInput::make('notes')
                                    ->label(__('inventory.fields.line_notes'))
                                    ->maxLength(255),
                            ])))
                            ->defaultItems(1)
                            ->minItems(1)
                            ->reorderable(false)
                            ->addActionLabel(__('inventory.fields.add_line')),
                    ]),
            ]);
    }
}
