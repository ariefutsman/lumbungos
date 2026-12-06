<?php

declare(strict_types=1);

namespace App\Filament\Resources\SalesInvoices\Schemas;

use App\Domain\Period\Services\PeriodService;
use App\Domain\Sales\Enums\SalesInvoiceKind;
use App\Domain\Sales\Models\Customer;
use App\Domain\Sales\Services\SalesInvoiceCalculator;
use App\Domain\Tax\Enums\TaxType;
use App\Domain\Tax\Services\TaxSettingsService;
use App\Filament\Support\InventoryOptions;
use App\Filament\Support\MoneyInput;
use App\Filament\Support\QuantityInput;
use App\Filament\Support\SalesOptions;
use App\Support\Formatting\Rupiah;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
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
 * Form faktur penjualan kredit/tunai. Total & pajak dihitung live dengan kalkulator yang sama dengan posting.
 */
class SalesInvoiceForm
{
    public static function configure(Schema $schema): Schema
    {
        $taxes = app(TaxSettingsService::class)->get();

        return $schema
            ->components([
                Section::make()
                    ->columns(3)
                    ->columnSpanFull()
                    ->description(__('sales.invoice.help'))
                    ->schema([
                        ToggleButtons::make('kind')
                            ->label(__('sales.fields.kind'))
                            ->options([
                                SalesInvoiceKind::Credit->value => SalesInvoiceKind::Credit->label(),
                                SalesInvoiceKind::Cash->value => SalesInvoiceKind::Cash->label(),
                            ])
                            ->default(SalesInvoiceKind::Credit->value)
                            ->inline()
                            ->grouped()
                            ->required()
                            ->live(),
                        DatePicker::make('date')
                            ->label(__('sales.fields.date'))
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->default(fn (): string => app(PeriodService::class)->today()->toDateString())
                            ->required()
                            ->live(onBlur: true),
                        Select::make('customer_id')
                            ->label(__('sales.fields.customer'))
                            ->options(fn (): array => SalesOptions::customers())
                            ->searchable()
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn (Set $set, mixed $state) => $set('payment_term_days', blank($state) ? null : Customer::query()->whereKey((int) $state)->value('payment_term_days'))),
                        Select::make('warehouse_id')
                            ->label(__('sales.fields.warehouse'))
                            ->options(fn (): array => InventoryOptions::warehouses())
                            ->default(fn (): ?int => InventoryOptions::defaultWarehouse())
                            ->required()
                            ->live()
                            ->native(false),
                        TextInput::make('payment_term_days')
                            ->label(__('sales.fields.payment_term_days'))
                            ->integer()
                            ->minValue(0)
                            ->maxValue(3650)
                            ->visible(fn (Get $get): bool => $get('kind') !== SalesInvoiceKind::Cash->value),
                        DatePicker::make('due_date')
                            ->label(__('sales.fields.due_date'))
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->helperText(__('sales.fields.due_date_help'))
                            ->visible(fn (Get $get): bool => $get('kind') !== SalesInvoiceKind::Cash->value),
                        Select::make('cash_bank_account_id')
                            ->label(__('sales.fields.cash_bank_account'))
                            ->options(fn (Get $get): array => SalesOptions::cashAccounts(SalesOptions::warehouseBranch($get('warehouse_id'))))
                            ->required(fn (Get $get): bool => $get('kind') === SalesInvoiceKind::Cash->value)
                            ->visible(fn (Get $get): bool => $get('kind') === SalesInvoiceKind::Cash->value)
                            ->native(false),
                        TextInput::make('reference')
                            ->label(__('sales.fields.reference'))
                            ->maxLength(100),
                    ]),
                Section::make(__('sales.fields.lines'))
                    ->columnSpanFull()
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
                                        $set('unit_price', SalesOptions::unitPrice($state, $unit));
                                    }),
                                Select::make('unit_id')
                                    ->label(__('sales.fields.unit'))
                                    ->options(fn (Get $get): array => InventoryOptions::units($get('product_id')))
                                    ->placeholder('–')
                                    ->selectablePlaceholder(false)
                                    ->required()
                                    ->live()
                                    ->afterStateUpdated(fn (Get $get, Set $set, mixed $state) => $set('unit_price', SalesOptions::unitPrice($get('product_id'), $state)))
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
                                Text::make(__('sales.fields.not_pkp'))
                                    ->color('gray')
                                    ->columnSpanFull()
                                    ->visible(! $taxes->isPkp),
                                Select::make('vat_rate_id')
                                    ->label(__('sales.fields.vat_rate'))
                                    ->options(fn (): array => SalesOptions::taxRates([TaxType::Vat]))
                                    ->default($taxes->defaultVatRateId)
                                    ->visible($taxes->isPkp)
                                    ->live()
                                    ->native(false),
                                Toggle::make('prices_include_vat')
                                    ->label(__('sales.fields.prices_include_vat'))
                                    ->default($taxes->pricesIncludeVat)
                                    ->visible($taxes->isPkp)
                                    ->inline(false)
                                    ->live(),
                                Select::make('withholding_rate_id')
                                    ->label(__('sales.fields.withholding_rate'))
                                    ->options(fn (): array => SalesOptions::taxRates([TaxType::Pph23, TaxType::Pph42]))
                                    ->helperText(__('sales.fields.withholding_rate_help'))
                                    ->live()
                                    ->native(false)
                                    ->columnSpanFull(),
                                TextInput::make('tax_invoice_number')
                                    ->label(__('sales.fields.tax_invoice_number'))
                                    ->maxLength(50)
                                    ->visible($taxes->isPkp),
                                DatePicker::make('tax_invoice_date')
                                    ->label(__('sales.fields.tax_invoice_date'))
                                    ->native(false)
                                    ->displayFormat('d/m/Y')
                                    ->visible($taxes->isPkp),
                                MoneyInput::make('document_discount')
                                    ->label(__('sales.fields.document_discount'))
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
            $calculation = app(SalesInvoiceCalculator::class)->calculate([
                'prices_include_vat' => (bool) $get('prices_include_vat'),
                'vat_rate_id' => $get('vat_rate_id'),
                'withholding_rate_id' => $get('withholding_rate_id'),
                'document_discount' => $get('document_discount'),
                'lines' => $get('lines') ?? [],
            ], CarbonImmutable::parse((string) ($get('date') ?: 'today')));
        } catch (Throwable) {
            return [['label' => __('sales.fields.total'), 'value' => '–', 'strong' => true]];
        }

        $tax = $calculation->tax;
        $rows = [['label' => __('sales.fields.subtotal'), 'value' => Rupiah::display($tax->subtotal)]];

        if (! $tax->lineDiscount->plus($tax->documentDiscount)->isZero()) {
            $rows[] = ['label' => __('sales.fields.discount_total'), 'value' => '−'.Rupiah::display($tax->lineDiscount->plus($tax->documentDiscount))];
        }

        $rows[] = ['label' => __('sales.fields.dpp'), 'value' => Rupiah::display($tax->dpp)];

        if ($calculation->vatRate !== null) {
            $rows[] = ['label' => __('sales.fields.vat').' ('.$calculation->vatRate->effectiveRateLabel().')', 'value' => Rupiah::display($tax->vat)];
        }

        $rows[] = ['label' => __('sales.fields.total'), 'value' => Rupiah::display($tax->total()), 'strong' => true];

        if ($calculation->withholdingRate !== null) {
            $rows[] = ['label' => __('sales.fields.withholding').' ('.$calculation->withholdingRate->effectiveRateLabel().')', 'value' => '−'.Rupiah::display($tax->withholding)];
            $rows[] = ['label' => __('sales.fields.cash_received'), 'value' => Rupiah::display($tax->amountDue())];
        }

        return $rows;
    }
}
