<?php

declare(strict_types=1);

namespace App\Filament\Resources\PurchaseInvoices\Schemas;

use App\Domain\Period\Services\PeriodService;
use App\Domain\Purchasing\Enums\PurchaseInvoiceKind;
use App\Domain\Purchasing\Models\Supplier;
use App\Domain\Purchasing\Services\PurchaseInvoiceCalculator;
use App\Domain\Tax\Enums\TaxType;
use App\Domain\Tax\Services\TaxSettingsService;
use App\Filament\Support\InventoryOptions;
use App\Filament\Support\MoneyInput;
use App\Filament\Support\PurchaseOptions;
use App\Filament\Support\QuantityInput;
use App\Filament\Support\SalesOptions;
use App\Support\Formatting\Rupiah;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
use Throwable;

/**
 * Form faktur pembelian. Total & pajak dihitung live dengan kalkulator yang sama dengan posting.
 */
class PurchaseInvoiceForm
{
    public static function configure(Schema $schema): Schema
    {
        $taxes = app(TaxSettingsService::class)->get();

        return $schema
            ->components([
                Section::make()
                    ->columns(3)
                    ->columnSpanFull()
                    ->description(__('purchasing.invoice.help'))
                    ->schema([
                        Hidden::make('kind')
                            ->default(PurchaseInvoiceKind::Credit->value),
                        DatePicker::make('date')
                            ->label(__('sales.fields.date'))
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->default(fn (): string => app(PeriodService::class)->today()->toDateString())
                            ->required()
                            ->live(onBlur: true),
                        Select::make('supplier_id')
                            ->label(__('purchasing.fields.supplier'))
                            ->options(fn (): array => PurchaseOptions::suppliers())
                            ->searchable()
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn (Set $set, mixed $state) => $set('payment_term_days', blank($state) ? null : Supplier::query()->whereKey((int) $state)->value('payment_term_days'))),
                        Select::make('warehouse_id')
                            ->label(__('sales.fields.warehouse'))
                            ->options(fn (): array => InventoryOptions::warehouses())
                            ->default(fn (): ?int => InventoryOptions::defaultWarehouse())
                            ->required()
                            ->native(false),
                        TextInput::make('reference')
                            ->label(__('purchasing.fields.reference'))
                            ->maxLength(100),
                        TextInput::make('payment_term_days')
                            ->label(__('sales.fields.payment_term_days'))
                            ->integer()
                            ->minValue(0)
                            ->maxValue(3650),
                        DatePicker::make('due_date')
                            ->label(__('sales.fields.due_date'))
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->helperText(__('sales.fields.due_date_help')),
                    ]),
                Section::make(__('sales.fields.lines'))
                    ->columnSpanFull()
                    ->description(__('purchasing.fields.last_purchase_price_help'))
                    ->schema([
                        Repeater::make('lines')
                            ->hiddenLabel()
                            ->table([
                                TableColumn::make(__('sales.fields.product'))->markAsRequired()->width('24%'),
                                TableColumn::make(__('sales.fields.unit'))->markAsRequired()->width('14%'),
                                TableColumn::make(__('sales.fields.quantity'))->markAsRequired()->alignment(Alignment::End)->width('8%'),
                                TableColumn::make(__('sales.fields.unit_price'))->markAsRequired()->alignment(Alignment::End)->width('14%'),
                                TableColumn::make(__('sales.fields.discount_percent'))->alignment(Alignment::End)->width('8%'),
                                TableColumn::make(__('sales.fields.discount'))->alignment(Alignment::End)->width('12%'),
                                TableColumn::make(__('sales.fields.line_notes')),
                            ])
                            ->schema([
                                Select::make('product_id')
                                    ->label(__('sales.fields.product'))
                                    ->options(fn (): array => SalesOptions::products())
                                    ->searchable()
                                    ->required()
                                    ->live()
                                    ->afterStateUpdated(function (Set $set, mixed $state): void {
                                        $unit = InventoryOptions::baseUnit($state);
                                        $set('unit_id', $unit);
                                        $set('unit_price', PurchaseOptions::unitPrice($state, $unit));
                                    }),
                                Select::make('unit_id')
                                    ->label(__('sales.fields.unit'))
                                    ->options(fn (Get $get): array => InventoryOptions::units($get('product_id')))
                                    ->placeholder('–')
                                    ->selectablePlaceholder(false)
                                    ->required()
                                    ->live()
                                    ->afterStateUpdated(fn (Get $get, Set $set, mixed $state) => $set('unit_price', PurchaseOptions::unitPrice($get('product_id'), $state)))
                                    ->native(false),
                                QuantityInput::make('quantity')
                                    ->label(__('sales.fields.quantity'))
                                    ->default('1')
                                    ->required()
                                    ->live(onBlur: true)
                                    ->extraInputAttributes(['class' => 'lumbung-money']),
                                MoneyInput::make('unit_price')
                                    ->label(__('sales.fields.unit_price'))
                                    ->prefix(null)
                                    ->required()
                                    ->live(onBlur: true)
                                    ->extraInputAttributes(['class' => 'lumbung-money']),
                                TextInput::make('discount_percent')
                                    ->label(__('sales.fields.discount_percent'))
                                    ->inputMode('decimal')
                                    ->rule('regex:/^\d{1,3}(\.\d{1,4})?$/')
                                    ->live(onBlur: true)
                                    ->extraInputAttributes(['class' => 'lumbung-money']),
                                MoneyInput::make('discount')
                                    ->label(__('sales.fields.discount'))
                                    ->prefix(null)
                                    ->disabled(fn (Get $get): bool => filled($get('discount_percent')))
                                    ->live(onBlur: true)
                                    ->extraInputAttributes(['class' => 'lumbung-money']),
                                TextInput::make('notes')
                                    ->label(__('sales.fields.line_notes'))
                                    ->maxLength(255),
                            ])
                            ->defaultItems(1)
                            ->minItems(1)
                            ->reorderable(false)
                            ->live()
                            ->addActionLabel(__('sales.fields.add_line')),
                    ]),
                Grid::make(['default' => 1, 'lg' => 5])
                    ->columnSpanFull()
                    ->schema([
                        Section::make(__('sales.fields.taxes'))
                            ->columnSpan(['lg' => 3])
                            ->columns(2)
                            ->schema([
                                Text::make(__('purchasing.fields.supplier_not_pkp'))
                                    ->color('gray')
                                    ->columnSpanFull()
                                    ->visible(fn (Get $get): bool => filled($get('supplier_id')) && ! PurchaseOptions::supplierIsPkp($get('supplier_id'))),
                                Text::make(__('purchasing.fields.vat_capitalized'))
                                    ->color('gray')
                                    ->columnSpanFull()
                                    ->visible(fn (Get $get): bool => ! $taxes->isPkp && PurchaseOptions::supplierIsPkp($get('supplier_id'))),
                                Select::make('vat_rate_id')
                                    ->label(__('sales.fields.vat_rate'))
                                    ->options(fn (): array => SalesOptions::taxRates([TaxType::Vat]))
                                    ->default($taxes->defaultVatRateId)
                                    ->helperText(__('purchasing.fields.vat_rate_help'))
                                    ->visible(fn (Get $get): bool => PurchaseOptions::supplierIsPkp($get('supplier_id')))
                                    ->live()
                                    ->native(false),
                                Toggle::make('prices_include_vat')
                                    ->label(__('sales.fields.prices_include_vat'))
                                    ->default($taxes->pricesIncludeVat)
                                    ->visible(fn (Get $get): bool => PurchaseOptions::supplierIsPkp($get('supplier_id')))
                                    ->inline(false)
                                    ->live(),
                                Select::make('withholding_rate_id')
                                    ->label(__('purchasing.fields.withholding_rate'))
                                    ->options(fn (): array => SalesOptions::taxRates([TaxType::Pph23, TaxType::Pph42]))
                                    ->helperText(__('purchasing.fields.withholding_rate_help'))
                                    ->live()
                                    ->native(false)
                                    ->columnSpanFull(),
                                TextInput::make('tax_invoice_number')
                                    ->label(__('sales.fields.tax_invoice_number'))
                                    ->maxLength(50)
                                    ->visible(fn (Get $get): bool => PurchaseOptions::supplierIsPkp($get('supplier_id'))),
                                DatePicker::make('tax_invoice_date')
                                    ->label(__('sales.fields.tax_invoice_date'))
                                    ->native(false)
                                    ->displayFormat('d/m/Y')
                                    ->visible(fn (Get $get): bool => PurchaseOptions::supplierIsPkp($get('supplier_id'))),
                                MoneyInput::make('document_discount')
                                    ->label(__('sales.fields.document_discount'))
                                    ->live(onBlur: true),
                                MoneyInput::make('additional_cost')
                                    ->label(__('purchasing.fields.additional_cost'))
                                    ->helperText(__('purchasing.fields.additional_cost_help'))
                                    ->live(onBlur: true),
                                Textarea::make('notes')
                                    ->label(__('sales.fields.notes'))
                                    ->rows(2)
                                    ->maxLength(1000)
                                    ->columnSpanFull(),
                            ]),
                        Section::make(__('sales.fields.total'))
                            ->columnSpan(['lg' => 2])
                            ->schema([
                                View::make('filament.sales.totals')
                                    ->viewData(fn (Get $get): array => ['rows' => self::totals($get)]),
                            ]),
                    ]),
            ]);
    }

    /**
     * Ringkasan total live; input yang belum valid menampilkan tanda strip.
     *
     * @return list<array{label: string, value: string, strong?: bool}>
     */
    public static function totals(Get $get): array
    {
        try {
            $supplier = Supplier::query()->findOrFail((int) $get('supplier_id'));
            $calculation = app(PurchaseInvoiceCalculator::class)->calculate([
                'prices_include_vat' => (bool) $get('prices_include_vat'),
                'vat_rate_id' => $get('vat_rate_id'),
                'withholding_rate_id' => $get('withholding_rate_id'),
                'document_discount' => $get('document_discount'),
                'additional_cost' => $get('additional_cost'),
                'lines' => $get('lines') ?? [],
            ], $supplier, CarbonImmutable::parse((string) ($get('date') ?: 'today')));
        } catch (Throwable) {
            return [['label' => __('sales.fields.total'), 'value' => '–', 'strong' => true]];
        }

        $totals = $calculation->totals;

        return self::summary(
            $totals,
            $calculation->vatRate?->effectiveRateLabel(),
            $calculation->withholdingRate?->effectiveRateLabel(),
        );
    }

    /**
     * Baris ringkasan yang sama untuk form dan halaman lihat.
     *
     * @param  array<string, Money>  $totals
     * @return list<array{label: string, value: string, strong?: bool}>
     */
    public static function summary(array $totals, ?string $vatLabel, ?string $withholdingLabel): array
    {
        $rows = [['label' => __('sales.fields.subtotal'), 'value' => Rupiah::display($totals['subtotal'])]];
        $discount = $totals['line_discount']->plus($totals['document_discount']);

        if (! $discount->isZero()) {
            $rows[] = ['label' => __('sales.fields.discount_total'), 'value' => '−'.Rupiah::display($discount)];
        }

        $rows[] = ['label' => __('sales.fields.dpp'), 'value' => Rupiah::display($totals['dpp'])];

        if ($vatLabel !== null) {
            $rows[] = ['label' => __('sales.fields.vat').' ('.$vatLabel.')', 'value' => Rupiah::display($totals['vat'])];
        }

        if ($totals['additional_cost']->isPositive()) {
            $rows[] = ['label' => __('purchasing.fields.additional_cost'), 'value' => Rupiah::display($totals['additional_cost'])];
        }

        $rows[] = ['label' => __('sales.fields.total'), 'value' => Rupiah::display($totals['total']), 'strong' => true];

        if ($withholdingLabel !== null) {
            $rows[] = ['label' => __('sales.fields.withholding').' ('.$withholdingLabel.')', 'value' => '−'.Rupiah::display($totals['withholding'])];
            $rows[] = ['label' => __('purchasing.fields.payable'), 'value' => Rupiah::display($totals['payable'])];
        }

        return $rows;
    }
}
