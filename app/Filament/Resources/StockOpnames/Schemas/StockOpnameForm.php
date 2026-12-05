<?php

declare(strict_types=1);

namespace App\Filament\Resources\StockOpnames\Schemas;

use App\Domain\Inventory\Actions\FillStockOpnameLinesAction;
use App\Domain\Period\Services\PeriodService;
use App\Filament\Support\CostInput;
use App\Filament\Support\DomainAction;
use App\Filament\Support\InventoryOptions;
use App\Filament\Support\QuantityInput;
use App\Models\User;
use Filament\Actions\Action;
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
use Filament\Support\Icons\Heroicon;

/**
 * Form stok opname (D-049, D-050): qty dalam satuan dasar; stok sistem hanya informasi dan dihitung ulang saat posting.
 */
class StockOpnameForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columns(2)
                    ->columnSpanFull()
                    ->description(__('inventory.opname.help'))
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
                    ->key('linesSection')
                    ->columnSpanFull()
                    ->headerActions([
                        Action::make('fillSystem')
                            ->label(__('inventory.opname.fill_system'))
                            ->icon(Heroicon::OutlinedArrowPath)
                            ->color('gray')
                            ->action(function (Get $get, Set $set): void {
                                /** @var User $user */
                                $user = auth()->user();
                                $lines = DomainAction::run(fn (): array => app(FillStockOpnameLinesAction::class)->execute(
                                    $user,
                                    $get('warehouse_id'),
                                    $get('date'),
                                    array_values(array_filter((array) $get('lines'), 'is_array')),
                                ));

                                $set('lines', collect($lines)->map(fn (array $line): array => [
                                    ...$line,
                                    'system_quantity' => QuantityInput::trim((string) $line['system_quantity']),
                                    'physical_quantity' => QuantityInput::trim((string) $line['physical_quantity']),
                                ])->values()->mapWithKeys(fn (array $line, int $index): array => ['item'.$index => $line])->all());
                            }),
                    ])
                    ->schema([
                        Repeater::make('lines')
                            ->hiddenLabel()
                            ->table([
                                TableColumn::make(__('inventory.fields.product'))->markAsRequired()->width('34%'),
                                TableColumn::make(__('inventory.fields.system_quantity'))->alignment(Alignment::End)->width('13%'),
                                TableColumn::make(__('inventory.fields.physical_quantity'))->markAsRequired()->alignment(Alignment::End)->width('13%'),
                                TableColumn::make(__('inventory.fields.unit_cost'))->alignment(Alignment::End)->width('14%'),
                                TableColumn::make(__('inventory.fields.line_notes')),
                            ])
                            ->schema([
                                Select::make('product_id')
                                    ->label(__('inventory.fields.product'))
                                    ->options(fn (): array => InventoryOptions::products())
                                    ->searchable()
                                    ->required(),
                                TextInput::make('system_quantity')
                                    ->label(__('inventory.fields.system_quantity'))
                                    ->readOnly()
                                    ->placeholder('–')
                                    ->extraInputAttributes(['class' => 'lumbung-money']),
                                QuantityInput::make('physical_quantity')
                                    ->label(__('inventory.fields.physical_quantity'))
                                    ->required()
                                    ->extraInputAttributes(['class' => 'lumbung-money']),
                                CostInput::make('unit_cost')
                                    ->label(__('inventory.fields.unit_cost'))
                                    ->placeholder(__('inventory.fields.average_short'))
                                    ->extraInputAttributes(['class' => 'lumbung-money']),
                                TextInput::make('notes')
                                    ->label(__('inventory.fields.line_notes'))
                                    ->maxLength(255),
                            ])
                            ->defaultItems(0)
                            ->minItems(1)
                            ->reorderable(false)
                            ->addActionLabel(__('inventory.fields.add_line')),
                    ]),
            ]);
    }
}
