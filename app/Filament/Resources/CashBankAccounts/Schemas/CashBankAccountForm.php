<?php

declare(strict_types=1);

namespace App\Filament\Resources\CashBankAccounts\Schemas;

use App\Domain\CashBank\Enums\CashBankType;
use App\Domain\CashBank\Services\CashBankAccountService;
use App\Filament\Resources\Warehouses\Schemas\WarehouseForm;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

class CashBankAccountForm
{
    public static function configure(Schema $schema): Schema
    {
        $service = fn (): CashBankAccountService => app(CashBankAccountService::class);
        $isNewAccount = fn (Get $get, string $operation): bool => $operation === 'create' && $get('account_source') !== 'existing';
        $refreshCode = function (Get $get, Set $set) use ($service): void {
            if (filled($get('parent_id'))) {
                $set('code', $service()->suggestCode((int) $get('parent_id')));
            }
        };

        return $schema
            ->components([
                Section::make(__('master.cash_bank.sections.account'))
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        Select::make('type')
                            ->label(__('master.cash_bank.fields.type'))
                            ->options(CashBankType::options())
                            ->default(CashBankType::Bank->value)
                            ->required()
                            ->live()
                            ->afterStateUpdated(function (Get $get, Set $set, ?string $state, string $operation) use ($service, $refreshCode): void {
                                $type = CashBankType::tryFrom((string) $state);

                                if ($operation === 'create' && $type !== null) {
                                    $set('parent_id', $service()->defaultParentId($type));
                                    $refreshCode($get, $set);
                                }
                            })
                            ->native(false),
                        Radio::make('account_source')
                            ->label(__('master.cash_bank.fields.account_source'))
                            ->options(__('master.cash_bank.sources'))
                            ->default('new')
                            ->live()
                            ->visibleOn('create')
                            ->dehydrated(),
                        Select::make('account_id')
                            ->label(__('master.cash_bank.fields.account'))
                            ->options(fn (): array => $service()->unlinkedAccountOptions())
                            ->required()
                            ->searchable()
                            ->visible(fn (Get $get, string $operation): bool => $operation === 'create' && $get('account_source') === 'existing')
                            ->columnSpanFull(),
                        Select::make('parent_id')
                            ->label(__('master.cash_bank.fields.parent'))
                            ->options(fn (): array => $service()->parentOptions())
                            ->default(fn (): ?int => $service()->defaultParentId(CashBankType::Bank))
                            ->required()
                            ->live()
                            ->afterStateUpdated($refreshCode)
                            ->visible($isNewAccount),
                        TextInput::make('code')
                            ->label(__('master.cash_bank.fields.code'))
                            ->default(function () use ($service): ?string {
                                $parent = $service()->defaultParentId(CashBankType::Bank);

                                return $parent === null ? null : $service()->suggestCode($parent);
                            })
                            ->required()
                            ->maxLength(20)
                            ->visible($isNewAccount),
                        TextInput::make('account_code')
                            ->label(__('master.cash_bank.fields.code'))
                            ->helperText(__('master.cash_bank.account_help'))
                            ->disabled()
                            ->dehydrated(false)
                            ->visibleOn('edit'),
                        TextInput::make('name')
                            ->label(__('master.cash_bank.fields.name'))
                            ->helperText(__('master.cash_bank.name_help'))
                            ->required()
                            ->maxLength(150)
                            ->visible(fn (Get $get, string $operation): bool => $operation === 'edit' || $get('account_source') !== 'existing'),
                        Toggle::make('is_active')
                            ->label(__('master.cash_bank.fields.is_active'))
                            ->default(true)
                            ->visibleOn('edit'),
                    ]),
                Section::make(__('master.cash_bank.sections.details'))
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('bank_name')
                            ->label(__('master.cash_bank.fields.bank_name'))
                            ->required(fn (Get $get): bool => $get('type') === CashBankType::Bank->value)
                            ->maxLength(100),
                        TextInput::make('account_number')
                            ->label(__('master.cash_bank.fields.account_number'))
                            ->maxLength(50),
                        TextInput::make('account_holder')
                            ->label(__('master.cash_bank.fields.account_holder'))
                            ->maxLength(150),
                        Select::make('branch_id')
                            ->label(__('master.cash_bank.fields.branch'))
                            ->helperText(__('master.cash_bank.branch_help'))
                            ->options(fn (): array => WarehouseForm::branchOptions())
                            ->in(fn (): array => array_keys(WarehouseForm::branchOptions()))
                            ->placeholder(__('master.all_branches'))
                            ->native(false),
                        Textarea::make('notes')
                            ->label(__('master.cash_bank.fields.notes'))
                            ->rows(2)
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
