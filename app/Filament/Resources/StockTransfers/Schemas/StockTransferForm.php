<?php

declare(strict_types=1);

namespace App\Filament\Resources\StockTransfers\Schemas;

use App\Domain\Period\Services\PeriodService;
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
 * Form transfer stok: gudang asal & tujuan harus berbeda (D-053). Biaya mengikuti rata-rata gudang asal saat posting.
 */
class StockTransferForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columns(3)
                    ->columnSpanFull()
                    ->description(__('inventory.transfer.help'))
                    ->schema([
                        DatePicker::make('date')
                            ->label(__('inventory.fields.date'))
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->default(fn (): string => app(PeriodService::class)->today()->toDateString())
                            ->required(),
                        Select::make('warehouse_id')
                            ->label(__('inventory.fields.from_warehouse'))
                            ->options(fn (): array => InventoryOptions::warehouses())
                            ->default(fn (): ?int => InventoryOptions::defaultWarehouse())
                            ->required()
                            ->native(false),
                        Select::make('to_warehouse_id')
                            ->label(__('inventory.fields.to_warehouse'))
                            ->options(fn (): array => InventoryOptions::warehouses())
                            ->different('warehouse_id')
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
                            ->table([
                                TableColumn::make(__('inventory.fields.product'))->markAsRequired()->width('40%'),
                                TableColumn::make(__('inventory.fields.unit'))->markAsRequired()->width('15%'),
                                TableColumn::make(__('inventory.fields.quantity'))->markAsRequired()->alignment(Alignment::End)->width('15%'),
                                TableColumn::make(__('inventory.fields.line_notes')),
                            ])
                            ->schema([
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
                                QuantityInput::make('quantity')
                                    ->label(__('inventory.fields.quantity'))
                                    ->required()
                                    ->extraInputAttributes(['class' => 'lumbung-money']),
                                TextInput::make('notes')
                                    ->label(__('inventory.fields.line_notes'))
                                    ->maxLength(255),
                            ])
                            ->defaultItems(1)
                            ->minItems(1)
                            ->reorderable(false)
                            ->addActionLabel(__('inventory.fields.add_line')),
                    ]),
            ]);
    }
}
