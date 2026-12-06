<?php

declare(strict_types=1);

namespace App\Filament\Resources\Receipts\Schemas;

use App\Domain\Period\Services\PeriodService;
use App\Domain\Sales\Models\SalesInvoice;
use App\Domain\Shared\Support\NumberInput;
use App\Filament\Support\BranchOptions;
use App\Filament\Support\MoneyInput;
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
 * Form penerimaan: uang diterima + alokasi ke faktur (sebagian/penuh, PPh dipotong per faktur).
 */
class ReceiptForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columns(3)
                    ->columnSpanFull()
                    ->description(__('sales.receipt.help'))
                    ->schema([
                        DatePicker::make('date')
                            ->label(__('sales.fields.date'))
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->default(fn (): string => app(PeriodService::class)->today()->toDateString())
                            ->required(),
                        Select::make('customer_id')
                            ->label(__('sales.fields.customer'))
                            ->options(fn (): array => SalesOptions::customers())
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
                            ->label(__('sales.fields.received_amount'))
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
                Section::make(__('sales.fields.allocations'))
                    ->key('allocationsSection')
                    ->columnSpanFull()
                    ->headerActions([
                        Action::make('fillOpen')
                            ->label(__('sales.receipt.fill_open'))
                            ->color('gray')
                            ->disabled(fn (Get $get): bool => blank($get('customer_id')))
                            ->action(function (Get $get, Set $set): void {
                                $rows = self::openRows($get('customer_id'));
                                $set('allocations', $rows);

                                Notification::make()
                                    ->title($rows === [] ? __('sales.receipt.no_open') : __('sales.receipt.filled', ['count' => count($rows)]))
                                    ->{$rows === [] ? 'warning' : 'success'}()
                                    ->send();
                            }),
                    ])
                    ->schema([
                        Repeater::make('allocations')
                            ->hiddenLabel()
                            ->table([
                                TableColumn::make(__('sales.fields.invoice'))->markAsRequired()->width('50%'),
                                TableColumn::make(__('sales.fields.allocation_amount'))->markAsRequired()->alignment(Alignment::End)->width('25%'),
                                TableColumn::make(__('sales.fields.allocation_withholding'))->alignment(Alignment::End),
                            ])
                            ->schema([
                                Select::make('sales_invoice_id')
                                    ->label(__('sales.fields.invoice'))
                                    ->options(fn (Get $get): array => SalesOptions::openInvoices($get('../../customer_id')))
                                    ->required()
                                    ->live()
                                    ->afterStateUpdated(function (Set $set, mixed $state): void {
                                        $invoice = blank($state) ? null : SalesInvoice::query()->find((int) $state);
                                        $set('amount', $invoice?->amount_due->toDecimalString());
                                        $set('withholding', $invoice === null || $invoice->remainingWithholding()->isZero() ? null : $invoice->remainingWithholding()->toDecimalString());
                                    })
                                    ->native(false),
                                MoneyInput::make('amount')
                                    ->label(__('sales.fields.allocation_amount'))
                                    ->prefix(null)
                                    ->required()
                                    ->live(onBlur: true)
                                    ->extraInputAttributes(['class' => 'lumbung-money']),
                                MoneyInput::make('withholding')
                                    ->label(__('sales.fields.allocation_withholding'))
                                    ->prefix(null)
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
     * Faktur terbuka pelanggan: sisa piutang penuh, PPh = sisa perkiraan PPh di faktur.
     *
     * @return list<array{sales_invoice_id: int, amount: string, withholding: string|null}>
     */
    public static function openRows(mixed $customerId): array
    {
        /** @var User $user */
        $user = auth()->user();

        if (blank($customerId)) {
            return [];
        }

        return SalesInvoice::query()
            ->accessibleBy($user)
            ->posted()
            ->where('customer_id', (int) $customerId)
            ->where('amount_due', '>', 0)
            ->orderBy('due_date')
            ->orderBy('id')
            ->get()
            ->map(fn (SalesInvoice $invoice): array => [
                'sales_invoice_id' => $invoice->id,
                'amount' => $invoice->amount_due->toDecimalString(),
                'withholding' => $invoice->remainingWithholding()->isZero() ? null : $invoice->remainingWithholding()->toDecimalString(),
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
            $received = Money::of(NumberInput::decimal(blank($get('amount')) ? '0' : $get('amount'), 2));
            $allocated = Money::zero();
            $withholding = Money::zero();

            foreach ((array) ($get('allocations') ?? []) as $row) {
                $allocated = $allocated->plus(Money::of(NumberInput::decimal(blank($row['amount'] ?? null) ? '0' : $row['amount'], 2)));
                $withholding = $withholding->plus(Money::of(NumberInput::decimal(blank($row['withholding'] ?? null) ? '0' : $row['withholding'], 2)));
            }
        } catch (Throwable) {
            return [['label' => __('sales.fields.deposit_amount'), 'value' => '–']];
        }

        $deposit = $received->minus($allocated->minus($withholding));

        return array_values(array_filter([
            ['label' => __('sales.fields.allocated_total'), 'value' => Rupiah::display($allocated)],
            $withholding->isZero() ? null : ['label' => __('sales.fields.allocation_withholding'), 'value' => '−'.Rupiah::display($withholding)],
            ['label' => __('sales.fields.received_amount'), 'value' => Rupiah::display($received)],
            ['label' => __('sales.fields.deposit_amount'), 'value' => Rupiah::display($deposit), 'strong' => true],
        ]));
    }
}
