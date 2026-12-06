<?php

declare(strict_types=1);

namespace App\Filament\Resources\SalesReturns\Schemas;

use App\Domain\Period\Services\PeriodService;
use App\Domain\Sales\Models\SalesInvoice;
use App\Domain\Sales\Models\SalesInvoiceLine;
use App\Filament\Support\InventoryOptions;
use App\Filament\Support\QuantityInput;
use App\Filament\Support\SalesOptions;
use App\Support\Quantity\Decimal;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;

/**
 * Form retur: pilih faktur asal, lalu isi qty retur per baris faktur (satuan baris faktur).
 */
class SalesReturnForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columns(3)
                    ->columnSpanFull()
                    ->description(__('sales.return.help'))
                    ->schema([
                        Select::make('sales_invoice_id')
                            ->label(__('sales.fields.source_invoice'))
                            ->options(fn (): array => SalesOptions::returnableInvoices())
                            ->searchable()
                            ->required()
                            ->live()
                            ->afterStateUpdated(function (Set $set, mixed $state): void {
                                $invoice = blank($state) ? null : SalesInvoice::query()->find((int) $state);
                                $set('warehouse_id', $invoice?->warehouse_id);
                                $set('lines', $invoice === null ? [] : self::lineRows($invoice));
                            }),
                        DatePicker::make('date')
                            ->label(__('sales.fields.date'))
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->default(fn (): string => app(PeriodService::class)->today()->toDateString())
                            ->required(),
                        Select::make('warehouse_id')
                            ->label(__('sales.fields.warehouse'))
                            ->options(fn (): array => InventoryOptions::warehouses())
                            ->native(false),
                        Textarea::make('notes')
                            ->label(__('sales.fields.notes'))
                            ->rows(2)
                            ->maxLength(1000)
                            ->columnSpanFull(),
                    ]),
                Section::make(__('sales.fields.lines'))
                    ->columnSpanFull()
                    ->schema([
                        Text::make(__('sales.return.pick_invoice_first'))
                            ->color('gray')
                            ->visible(fn (Get $get): bool => blank($get('sales_invoice_id'))),
                        Repeater::make('lines')
                            ->hiddenLabel()
                            ->visible(fn (Get $get): bool => filled($get('sales_invoice_id')))
                            ->table([
                                TableColumn::make(__('sales.fields.product'))->width('34%'),
                                TableColumn::make(__('sales.fields.sold_quantity'))->alignment(Alignment::End)->width('13%'),
                                TableColumn::make(__('sales.fields.returnable_quantity'))->alignment(Alignment::End)->width('13%'),
                                TableColumn::make(__('sales.fields.return_quantity'))->alignment(Alignment::End)->width('13%'),
                                TableColumn::make(__('sales.fields.line_notes')),
                            ])
                            ->schema([
                                Hidden::make('sales_invoice_line_id'),
                                TextInput::make('product')
                                    ->label(__('sales.fields.product'))
                                    ->disabled()
                                    ->dehydrated(false),
                                TextInput::make('sold')
                                    ->label(__('sales.fields.sold_quantity'))
                                    ->disabled()
                                    ->dehydrated(false)
                                    ->extraInputAttributes(['class' => 'lumbung-money']),
                                TextInput::make('available')
                                    ->label(__('sales.fields.returnable_quantity'))
                                    ->disabled()
                                    ->dehydrated(false)
                                    ->extraInputAttributes(['class' => 'lumbung-money']),
                                QuantityInput::make('quantity')
                                    ->label(__('sales.fields.return_quantity'))
                                    ->extraInputAttributes(['class' => 'lumbung-money']),
                                TextInput::make('notes')
                                    ->label(__('sales.fields.line_notes'))
                                    ->maxLength(255),
                            ])
                            ->addable(false)
                            ->reorderable(false),
                    ]),
            ]);
    }

    /**
     * Baris faktur asal dengan qty terjual & sisa yang bisa diretur (satuan baris faktur).
     *
     * @param  array<int, array{quantity?: string|null, notes?: string|null}>  $current  qty retur draft per baris faktur
     * @return list<array<string, mixed>>
     */
    public static function lineRows(SalesInvoice $invoice, array $current = []): array
    {
        return $invoice->lines()->with(['product', 'unit'])->get()
            ->map(function (SalesInvoiceLine $line) use ($current): array {
                $remaining = BigDecimal::of((string) $line->base_quantity)->minus((string) $line->returned_quantity)
                    ->dividedBy((string) $line->ratio, 4, RoundingMode::Down);

                return [
                    'sales_invoice_line_id' => $line->id,
                    'product' => $line->product?->label(),
                    'sold' => Decimal::display((string) $line->quantity).' '.$line->unit?->code,
                    'available' => Decimal::display((string) $remaining).' '.$line->unit?->code,
                    'quantity' => $current[$line->id]['quantity'] ?? null,
                    'notes' => $current[$line->id]['notes'] ?? null,
                ];
            })
            ->all();
    }
}
