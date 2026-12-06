<?php

declare(strict_types=1);

namespace App\Filament\Resources\CashTransfers\Schemas;

use App\Domain\Shared\Support\NumberInput;
use App\Filament\Resources\Concerns\CashTransactionForm;
use App\Filament\Support\BranchOptions;
use App\Filament\Support\CashOptions;
use App\Filament\Support\MoneyInput;
use App\Filament\Support\SalesOptions;
use App\Support\Formatting\Rupiah;
use App\Support\Money\Money;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Throwable;

/**
 * Form transfer kas/bank, termasuk antar cabang (D-084).
 */
class CashTransferForm
{
    public static function configure(Schema $schema): Schema
    {
        $toBranch = fn (Get $get): ?int => filled($get('to_branch_id')) ? (int) $get('to_branch_id') : (blank($get('branch_id')) ? null : (int) $get('branch_id'));

        return $schema
            ->components([
                Section::make()
                    ->columns(3)
                    ->columnSpanFull()
                    ->description(__('cash.transfer.help'))
                    ->schema([
                        ...CashTransactionForm::header('cash.fields.from_account', 'cash.fields.from_branch'),
                        TextInput::make('reference')
                            ->label(__('sales.fields.reference'))
                            ->maxLength(100),
                        Select::make('to_branch_id')
                            ->label(__('cash.fields.to_branch'))
                            ->helperText(__('cash.fields.to_branch_help'))
                            ->options(fn (): array => BranchOptions::forCurrentUser())
                            ->placeholder(__('cash.fields.from_branch'))
                            ->live()
                            ->afterStateUpdated(fn (Set $set) => $set('to_cash_bank_account_id', null))
                            ->native(false),
                        Select::make('to_cash_bank_account_id')
                            ->label(__('cash.fields.to_account'))
                            ->options(fn (Get $get): array => array_diff_key(SalesOptions::cashAccounts($toBranch($get)), [(int) $get('cash_bank_account_id') => true]))
                            ->helperText(fn (Get $get): ?string => CashOptions::balanceHint($get('to_cash_bank_account_id'), $toBranch($get)))
                            ->required()
                            ->live()
                            ->native(false),
                        Textarea::make('notes')
                            ->label(__('sales.fields.notes'))
                            ->rows(2)
                            ->maxLength(1000)
                            ->columnSpanFull(),
                    ]),
                Section::make(__('cash.fields.total'))
                    ->columns(3)
                    ->columnSpanFull()
                    ->schema([
                        MoneyInput::make('amount')
                            ->label(__('cash.fields.transfer_amount'))
                            ->required()
                            ->live(onBlur: true)
                            ->extraInputAttributes(['class' => 'lumbung-money']),
                        MoneyInput::make('fee')
                            ->label(__('cash.fields.fee'))
                            ->helperText(__('cash.fields.fee_help'))
                            ->live(onBlur: true)
                            ->extraInputAttributes(['class' => 'lumbung-money']),
                        View::make('filament.sales.totals')
                            ->viewData(fn (Get $get): array => ['rows' => self::totals($get)]),
                    ]),
            ]);
    }

    /**
     * @return list<array{label: string, value: string, strong?: bool}>
     */
    private static function totals(Get $get): array
    {
        try {
            $amount = Money::of(NumberInput::decimal(blank($get('amount')) ? '0' : $get('amount'), 2));
            $fee = Money::of(NumberInput::decimal(blank($get('fee')) ? '0' : $get('fee'), 2));
        } catch (Throwable) {
            return [['label' => __('cash.fields.total_out'), 'value' => '–', 'strong' => true]];
        }

        return [['label' => __('cash.fields.total_out'), 'value' => Rupiah::display($amount->plus($fee)), 'strong' => true]];
    }
}
