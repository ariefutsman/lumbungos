<?php

declare(strict_types=1);

namespace App\Filament\Resources\SupplierPayments\Schemas;

use App\Domain\Period\Services\PeriodService;
use App\Domain\Purchasing\Models\PurchaseInvoice;
use App\Domain\Shared\Support\NumberInput;
use App\Filament\Support\BranchOptions;
use App\Filament\Support\MoneyInput;
use App\Filament\Support\PurchaseOptions;
use App\Filament\Support\SalesOptions;
use App\Models\User;
use App\Support\Formatting\Rupiah;
use App\Support\Money\Money;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
use Throwable;

/**
 * Form pembayaran supplier: uang dibayar + alokasi ke faktur pembelian (sebagian/penuh).
 */
class SupplierPaymentForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columns(3)
                    ->columnSpanFull()
                    ->description(__('purchasing.payment.help'))
                    ->schema([
                        DatePicker::make('date')
                            ->label(__('sales.fields.date'))
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->default(fn (): string => app(PeriodService::class)->today()->toDateString())
                            ->required(),
                        Select::make('supplier_id')
                            ->label(__('purchasing.fields.supplier'))
                            ->options(fn (): array => PurchaseOptions::suppliers())
                            ->searchable()
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn (Set $set) => $set('allocations', [])),
                        Select::make('branch_id')
                            ->label(__('sales.fields.branch'))
                            ->options(fn (): array => BranchOptions::forCurrentUser())
                            ->default(fn (): ?int => BranchOptions::defaultForCurrentUser())
                            ->required()
                            ->live()
                            ->native(false),
                        Select::make('cash_bank_account_id')
                            ->label(__('sales.fields.cash_bank_account'))
                            ->options(fn (Get $get): array => SalesOptions::cashAccounts(blank($get('branch_id')) ? null : (int) $get('branch_id')))
                            ->required()
                            ->native(false),
                        MoneyInput::make('amount')
                            ->label(__('purchasing.fields.paid_amount'))
                            ->required()
                            ->live(onBlur: true)
                            ->extraInputAttributes(['class' => 'lumbung-money']),
                        TextInput::make('reference')
                            ->label(__('sales.fields.reference'))
                            ->maxLength(100),
                        Textarea::make('notes')
                            ->label(__('sales.fields.notes'))
                            ->rows(2)
                            ->maxLength(1000)
                            ->columnSpanFull(),
                    ]),
                Section::make(__('purchasing.fields.allocations'))
                    ->key('allocationsSection')
                    ->columnSpanFull()
                    ->headerActions([
                        Action::make('fillOpen')
                            ->label(__('purchasing.payment.fill_open'))
                            ->color('gray')
                            ->disabled(fn (Get $get): bool => blank($get('supplier_id')))
                            ->action(function (Get $get, Set $set): void {
                                $rows = self::openRows($get('supplier_id'));
                                $set('allocations', $rows);

                                Notification::make()
                                    ->title($rows === [] ? __('purchasing.payment.no_open') : __('purchasing.payment.filled', ['count' => count($rows)]))
                                    ->{$rows === [] ? 'warning' : 'success'}()
                                    ->send();
                            }),
                    ])
                    ->schema([
                        Repeater::make('allocations')
                            ->hiddenLabel()
                            ->table([
                                TableColumn::make(__('sales.fields.invoice'))->markAsRequired()->width('65%'),
                                TableColumn::make(__('purchasing.fields.allocation_amount'))->markAsRequired()->alignment(Alignment::End),
                            ])
                            ->schema([
                                Select::make('purchase_invoice_id')
                                    ->label(__('sales.fields.invoice'))
                                    ->options(fn (Get $get): array => PurchaseOptions::openInvoices($get('../../supplier_id')))
                                    ->required()
                                    ->live()
                                    ->afterStateUpdated(fn (Set $set, mixed $state) => $set('amount', blank($state) ? null : PurchaseInvoice::query()->find((int) $state)?->amount_due->toDecimalString()))
                                    ->native(false),
                                MoneyInput::make('amount')
                                    ->label(__('purchasing.fields.allocation_amount'))
                                    ->prefix(null)
                                    ->required()
                                    ->live(onBlur: true)
                                    ->extraInputAttributes(['class' => 'lumbung-money']),
                            ])
                            ->defaultItems(0)
                            ->reorderable(false)
                            ->live()
                            ->addActionLabel(__('sales.fields.add_line')),
                        View::make('filament.sales.totals')
                            ->viewData(fn (Get $get): array => ['rows' => self::summary($get)]),
                    ]),
            ]);
    }

    /**
     * Faktur pembelian terbuka supplier dengan sisa utang penuh.
     *
     * @return list<array{purchase_invoice_id: int, amount: string}>
     */
    public static function openRows(mixed $supplierId): array
    {
        /** @var User $user */
        $user = auth()->user();

        if (blank($supplierId)) {
            return [];
        }

        return PurchaseInvoice::query()
            ->accessibleBy($user)
            ->posted()
            ->where('supplier_id', (int) $supplierId)
            ->where('amount_due', '>', 0)
            ->orderBy('due_date')
            ->orderBy('id')
            ->get()
            ->map(fn (PurchaseInvoice $invoice): array => [
                'purchase_invoice_id' => $invoice->id,
                'amount' => $invoice->amount_due->toDecimalString(),
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<array{label: string, value: string, strong?: bool}>
     */
    private static function summary(Get $get): array
    {
        try {
            $paid = Money::of(NumberInput::decimal(blank($get('amount')) ? '0' : $get('amount'), 2));
            $allocated = Money::zero();

            foreach ((array) ($get('allocations') ?? []) as $row) {
                $allocated = $allocated->plus(Money::of(NumberInput::decimal(blank($row['amount'] ?? null) ? '0' : $row['amount'], 2)));
            }
        } catch (Throwable) {
            return [['label' => __('sales.fields.deposit_amount'), 'value' => '–']];
        }

        return [
            ['label' => __('purchasing.fields.allocated_total'), 'value' => Rupiah::display($allocated)],
            ['label' => __('purchasing.fields.paid_amount'), 'value' => Rupiah::display($paid)],
            ['label' => __('sales.fields.deposit_amount'), 'value' => Rupiah::display($paid->minus($allocated)), 'strong' => true],
        ];
    }
}
