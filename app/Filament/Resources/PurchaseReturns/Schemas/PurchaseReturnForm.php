<?php

declare(strict_types=1);

namespace App\Filament\Resources\PurchaseReturns\Schemas;

use App\Domain\Inventory\Enums\ProductType;
use App\Domain\Period\Services\PeriodService;
use App\Domain\Purchasing\Models\PurchaseInvoice;
use App\Domain\Purchasing\Models\PurchaseInvoiceLine;
use App\Filament\Support\InventoryOptions;
use App\Filament\Support\PurchaseOptions;
use App\Filament\Support\QuantityInput;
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
 * Form retur pembelian: pilih faktur asal, lalu isi qty retur per baris faktur (satuan baris faktur).
 */
class PurchaseReturnForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columns(3)
                    ->columnSpanFull()
                    ->description(__('purchasing.return.help'))
                    ->schema([
                        Select::make('purchase_invoice_id')
                            ->label(__('sales.fields.source_invoice'))
                            ->options(fn (): array => PurchaseOptions::returnableInvoices())
                            ->searchable()
                            ->required()
                            ->live()
                            ->afterStateUpdated(function (Set $set, mixed $state): void {
                                $invoice = blank($state) ? null : PurchaseInvoice::query()->find((int) $state);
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
                        Text::make(__('purchasing.return.pick_invoice_first'))
                            ->color('gray')
                            ->visible(fn (Get $get): bool => blank($get('purchase_invoice_id'))),
                        Repeater::make('lines')
                            ->hiddenLabel()
                            ->visible(fn (Get $get): bool => filled($get('purchase_invoice_id')))
                            ->table([
                                TableColumn::make(__('sales.fields.product'))->width('34%'),
                                TableColumn::make(__('purchasing.fields.purchased_quantity'))->alignment(Alignment::End)->width('13%'),
                                TableColumn::make(__('sales.fields.returnable_quantity'))->alignment(Alignment::End)->width('13%'),
                                TableColumn::make(__('sales.fields.return_quantity'))->alignment(Alignment::End)->width('13%'),
                                TableColumn::make(__('sales.fields.line_notes')),
                            ])
                            ->schema([
                                Hidden::make('purchase_invoice_line_id'),
                                TextInput::make('product')
                                    ->label(__('sales.fields.product'))
                                    ->disabled()
                                    ->dehydrated(false),
                                TextInput::make('purchased')
                                    ->label(__('purchasing.fields.purchased_quantity'))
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
     * Baris barang faktur asal (jasa tidak bisa diretur) dengan qty dibeli & sisa yang bisa diretur (satuan baris faktur).
     *
     * @param  array<int, array{quantity?: string|null, notes?: string|null}>  $current  qty retur draft per baris faktur
     * @return list<array<string, mixed>>
     */
    public static function lineRows(PurchaseInvoice $invoice, array $current = []): array
    {
        return $invoice->lines()->with(['product', 'unit'])->get()
            ->reject(fn (PurchaseInvoiceLine $line): bool => $line->product?->type === ProductType::Service)
            ->values()
            ->map(function (PurchaseInvoiceLine $line) use ($current): array {
                $remaining = BigDecimal::of((string) $line->base_quantity)->minus((string) $line->returned_quantity)
                    ->dividedBy((string) $line->ratio, 4, RoundingMode::Down);

                return [
                    'purchase_invoice_line_id' => $line->id,
                    'product' => $line->product?->label(),
                    'purchased' => Decimal::display((string) $line->quantity).' '.$line->unit?->code,
                    'available' => Decimal::display((string) $remaining).' '.$line->unit?->code,
                    'quantity' => $current[$line->id]['quantity'] ?? null,
                    'notes' => $current[$line->id]['notes'] ?? null,
                ];
            })
            ->all();
    }
}
