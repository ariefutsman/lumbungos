<?php

declare(strict_types=1);

namespace App\Filament\Resources\Accounts\Schemas;

use App\Domain\Accounting\Enums\AccountType;
use App\Domain\Accounting\Enums\CashFlowCategory;
use App\Domain\Accounting\Enums\NormalBalance;
use App\Domain\Accounting\Models\Account;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

class AccountForm
{
    public static function configure(Schema $schema): Schema
    {
        $isSystem = fn (?Account $record): bool => (bool) $record?->is_system;

        return $schema
            ->components([
                Section::make()
                    ->columns(2)
                    ->columnSpanFull()
                    ->description(fn (?Account $record): ?string => $record?->is_system ? __('accounting.account.system_help') : null)
                    ->schema([
                        Select::make('parent_id')
                            ->label(__('accounting.account.fields.parent'))
                            ->options(fn (?Account $record): array => Account::query()
                                ->headers()
                                ->when($record !== null, fn ($query) => $query->whereKeyNot($record->getKey()))
                                ->orderByRaw('code COLLATE "C"')
                                ->get()
                                ->mapWithKeys(fn (Account $account): array => [$account->id => $account->label()])
                                ->all())
                            ->searchable()
                            ->live()
                            ->afterStateUpdated(function (Get $get, Set $set, mixed $state): void {
                                $parent = filled($state) ? Account::query()->find((int) $state) : null;

                                if ($parent !== null) {
                                    $set('type', $parent->type->value);
                                    $set('normal_balance', $parent->type->defaultNormalBalance()->value);
                                }
                            })
                            ->columnSpanFull(),
                        TextInput::make('code')
                            ->label(__('accounting.account.fields.code'))
                            ->required()
                            ->maxLength(20),
                        TextInput::make('name')
                            ->label(__('accounting.account.fields.name'))
                            ->required()
                            ->maxLength(150),
                        Select::make('type')
                            ->label(__('accounting.account.fields.type'))
                            ->options(AccountType::options())
                            ->required()
                            ->live()
                            ->afterStateUpdated(function (Set $set, mixed $state): void {
                                $type = AccountType::tryFrom((string) $state);

                                if ($type !== null) {
                                    $set('normal_balance', $type->defaultNormalBalance()->value);
                                }
                            })
                            ->disabled($isSystem)
                            ->dehydrated()
                            ->native(false),
                        Select::make('normal_balance')
                            ->label(__('accounting.account.fields.normal_balance'))
                            ->helperText(__('accounting.account.normal_balance_help'))
                            ->options(NormalBalance::options())
                            ->required()
                            ->native(false),
                        Toggle::make('is_header')
                            ->label(__('accounting.account.fields.is_header'))
                            ->helperText(__('accounting.account.header_help'))
                            ->live()
                            ->disabled($isSystem)
                            ->dehydrated(),
                        Toggle::make('is_cash_bank')
                            ->label(__('accounting.account.fields.is_cash_bank'))
                            ->helperText(__('accounting.account.cash_bank_help'))
                            ->visible(fn (Get $get): bool => $get('type') === AccountType::Asset->value && ! $get('is_header')),
                        Select::make('cash_flow_category')
                            ->label(__('accounting.account.fields.cash_flow_category'))
                            ->helperText(__('accounting.account.cash_flow_help'))
                            ->options(CashFlowCategory::options())
                            ->placeholder(__('accounting.account.cash_flow_auto'))
                            ->native(false),
                        Toggle::make('is_active')
                            ->label(__('accounting.account.fields.is_active'))
                            ->default(true)
                            ->disabled($isSystem)
                            ->dehydrated(),
                        Textarea::make('description')
                            ->label(__('accounting.account.fields.description'))
                            ->rows(2)
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
