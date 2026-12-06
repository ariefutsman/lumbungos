<?php

declare(strict_types=1);

namespace App\Filament\Resources\Concerns;

use App\Domain\CashBank\Enums\CashTransactionType;
use App\Domain\CashBank\Services\CashTransactionCalculator;
use App\Domain\Period\Services\PeriodService;
use App\Domain\Purchasing\Models\Supplier;
use App\Domain\Tax\Enums\TaxType;
use App\Domain\Tax\Services\TaxSettingsService;
use App\Filament\Support\BranchOptions;
use App\Filament\Support\CashOptions;
use App\Filament\Support\MoneyInput;
use App\Filament\Support\PurchaseOptions;
use App\Filament\Support\SalesOptions;
use App\Support\Formatting\Rupiah;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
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
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
use Throwable;

/**
 * Form kas masuk & kas keluar: header, rincian akun (multi-baris), pajak (kas keluar), dan total live.
 */
final class CashTransactionForm
{
    public static function configure(Schema $schema, CashTransactionType $type): Schema
    {
        $out = $type === CashTransactionType::Out;

        return $schema
            ->components([
                Section::make()
                    ->columns(3)
                    ->columnSpanFull()
                    ->description(__('cash.'.$type->value.'.help'))
                    ->schema([
                        ...self::header(),
                        $out
                            ? Select::make('supplier_id')
                                ->label(__('cash.fields.supplier'))
                                ->helperText(__('cash.fields.supplier_help'))
                                ->options(fn (): array => PurchaseOptions::suppliers())
                                ->searchable()
                                ->live()
                            : Select::make('customer_id')
                                ->label(__('cash.fields.customer'))
                                ->options(fn (): array => CashOptions::customers())
                                ->searchable(),
                        TextInput::make('counterparty')
                            ->label(__($out ? 'cash.fields.paid_to' : 'cash.fields.received_from'))
                            ->maxLength(150),
                        TextInput::make('reference')
                            ->label(__('sales.fields.reference'))
                            ->maxLength(100),
                        Textarea::make('notes')
                            ->label(__('sales.fields.notes'))
                            ->rows(2)
                            ->maxLength(1000)
                            ->columnSpanFull(),
                    ]),
                Section::make(__('cash.fields.lines'))
                    ->columnSpanFull()
                    ->schema([
                        Repeater::make('lines')
                            ->hiddenLabel()
                            ->table(array_values(array_filter([
                                TableColumn::make(__('cash.fields.account'))->markAsRequired()->width($out ? '32%' : '40%'),
                                TableColumn::make(__('cash.fields.description')),
                                TableColumn::make(__('cash.fields.amount'))->markAsRequired()->alignment(Alignment::End)->width('18%'),
                                $out ? TableColumn::make(__('cash.fields.vat'))->alignment(Alignment::Center)->width('7%') : null,
                                $out ? TableColumn::make(__('cash.fields.withholding'))->alignment(Alignment::Center)->width('7%') : null,
                            ])))
                            ->schema(array_values(array_filter([
                                Select::make('account_id')
                                    ->label(__('cash.fields.account'))
                                    ->options(fn (): array => CashOptions::lineAccounts())
                                    ->searchable()
                                    ->required(),
                                TextInput::make('description')
                                    ->label(__('cash.fields.description'))
                                    ->maxLength(255),
                                MoneyInput::make('amount')
                                    ->label(__('cash.fields.amount'))
                                    ->prefix(null)
                                    ->required()
                                    ->live(onBlur: true)
                                    ->extraInputAttributes(['class' => 'lumbung-money']),
                                $out ? Checkbox::make('is_vat_applicable')->label(__('cash.fields.vat'))->hiddenLabel()->default(true)->live() : null,
                                $out ? Checkbox::make('is_withholding_applicable')->label(__('cash.fields.withholding'))->hiddenLabel()->live() : null,
                            ])))
                            ->defaultItems(1)
                            ->minItems(1)
                            ->reorderable(false)
                            ->live()
                            ->addActionLabel(__('sales.fields.add_line')),
                    ]),
                Grid::make(['default' => 1, 'lg' => 5])
                    ->columnSpanFull()
                    ->schema(array_values(array_filter([
                        $out ? self::taxSection() : null,
                        Section::make(__('cash.fields.total'))
                            ->columnSpan(['lg' => 2])
                            ->columnStart(['lg' => 4])
                            ->schema([
                                View::make('filament.sales.totals')
                                    ->viewData(fn (Get $get): array => ['rows' => self::totals($get, $type)]),
                            ]),
                    ]))),
            ]);
    }

    /**
     * Tanggal, cabang, dan rekening (dengan saldo saat ini).
     *
     * @return list<mixed>
     */
    public static function header(string $accountLabel = 'cash.fields.cash_bank_account', string $branchLabel = 'sales.fields.branch'): array
    {
        return [
            DatePicker::make('date')
                ->label(__('sales.fields.date'))
                ->native(false)
                ->displayFormat('d/m/Y')
                ->default(fn (): string => app(PeriodService::class)->today()->toDateString())
                ->required()
                ->live(onBlur: true),
            Select::make('branch_id')
                ->label(__($branchLabel))
                ->options(fn (): array => BranchOptions::forCurrentUser())
                ->default(fn (): ?int => BranchOptions::defaultForCurrentUser())
                ->required()
                ->live()
                ->native(false),
            Select::make('cash_bank_account_id')
                ->label(__($accountLabel))
                ->options(fn (Get $get): array => SalesOptions::cashAccounts(blank($get('branch_id')) ? null : (int) $get('branch_id')))
                ->helperText(fn (Get $get): ?string => CashOptions::balanceHint($get('cash_bank_account_id'), $get('branch_id')))
                ->required()
                ->live()
                ->native(false),
        ];
    }

    private static function taxSection(): Section
    {
        $taxes = app(TaxSettingsService::class)->get();
        $pkp = fn (Get $get): bool => PurchaseOptions::supplierIsPkp($get('supplier_id'));

        return Section::make(__('sales.fields.taxes'))
            ->columnSpan(['lg' => 3])
            ->columns(2)
            ->schema([
                Text::make(__('cash.fields.tax_needs_supplier'))
                    ->color('gray')
                    ->columnSpanFull()
                    ->visible(fn (Get $get): bool => blank($get('supplier_id'))),
                Text::make(__('cash.fields.supplier_not_pkp'))
                    ->color('gray')
                    ->columnSpanFull()
                    ->visible(fn (Get $get): bool => filled($get('supplier_id')) && ! $pkp($get)),
                Text::make(__('cash.fields.vat_capitalized'))
                    ->color('gray')
                    ->columnSpanFull()
                    ->visible(fn (Get $get): bool => ! $taxes->isPkp && $pkp($get)),
                Select::make('vat_rate_id')
                    ->label(__('sales.fields.vat_rate'))
                    ->options(fn (): array => SalesOptions::taxRates([TaxType::Vat]))
                    ->default($taxes->defaultVatRateId)
                    ->helperText(__('cash.fields.vat_rate_help'))
                    ->visible($pkp)
                    ->live()
                    ->native(false),
                Toggle::make('prices_include_vat')
                    ->label(__('sales.fields.prices_include_vat'))
                    ->default($taxes->pricesIncludeVat)
                    ->visible($pkp)
                    ->inline(false)
                    ->live(),
                Select::make('withholding_rate_id')
                    ->label(__('cash.fields.withholding_rate'))
                    ->options(fn (): array => SalesOptions::taxRates([TaxType::Pph21, TaxType::Pph23, TaxType::Pph42]))
                    ->helperText(__('cash.fields.withholding_rate_help'))
                    ->visible(fn (Get $get): bool => filled($get('supplier_id')))
                    ->live()
                    ->native(false)
                    ->columnSpanFull(),
                TextInput::make('tax_invoice_number')
                    ->label(__('sales.fields.tax_invoice_number'))
                    ->maxLength(50)
                    ->visible($pkp),
                DatePicker::make('tax_invoice_date')
                    ->label(__('sales.fields.tax_invoice_date'))
                    ->native(false)
                    ->displayFormat('d/m/Y')
                    ->visible($pkp),
            ]);
    }

    /**
     * @return list<array{label: string, value: string, strong?: bool}>
     */
    private static function totals(Get $get, CashTransactionType $type): array
    {
        try {
            $supplier = blank($get('supplier_id')) ? null : Supplier::query()->find((int) $get('supplier_id'));
            $calculation = app(CashTransactionCalculator::class)->calculate($type, [
                'prices_include_vat' => (bool) $get('prices_include_vat'),
                'vat_rate_id' => $get('vat_rate_id'),
                'withholding_rate_id' => $get('withholding_rate_id'),
                'lines' => $get('lines') ?? [],
            ], $supplier, CarbonImmutable::parse((string) ($get('date') ?: 'today')));
        } catch (Throwable) {
            return [['label' => __('cash.fields.total'), 'value' => '–', 'strong' => true]];
        }

        return self::summary($type, $calculation->totals, $calculation->vatRate?->effectiveRateLabel(), $calculation->withholdingRate?->effectiveRateLabel());
    }

    /**
     * Baris ringkasan yang sama untuk form dan halaman lihat.
     *
     * @param  array<string, Money>  $totals
     * @return list<array{label: string, value: string, strong?: bool}>
     */
    public static function summary(CashTransactionType $type, array $totals, ?string $vatLabel, ?string $withholdingLabel): array
    {
        if ($type === CashTransactionType::In) {
            return [['label' => __('cash.fields.received_amount'), 'value' => Rupiah::display($totals['amount']), 'strong' => true]];
        }

        $rows = [['label' => __('sales.fields.dpp'), 'value' => Rupiah::display($totals['dpp'])]];

        if ($vatLabel !== null) {
            $rows[] = ['label' => __('sales.fields.vat').' ('.$vatLabel.')', 'value' => Rupiah::display($totals['vat'])];
        }

        if ($withholdingLabel !== null) {
            $rows[] = ['label' => __('sales.fields.total'), 'value' => Rupiah::display($totals['dpp']->plus($totals['vat']))];
            $rows[] = ['label' => __('sales.fields.withholding').' ('.$withholdingLabel.')', 'value' => '−'.Rupiah::display($totals['withholding'])];
        }

        $rows[] = ['label' => __('cash.fields.paid_amount'), 'value' => Rupiah::display($totals['amount']), 'strong' => true];

        return $rows;
    }
}
