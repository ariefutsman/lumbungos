<?php

declare(strict_types=1);

namespace App\Filament\Resources\Customers\Schemas;

use App\Domain\Sales\Models\Customer;
use App\Filament\Support\AccountOverrideFields;
use App\Filament\Support\MoneyInput;
use App\Filament\Support\UniqueCompanyCode;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;

class CustomerForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('master.customer.sections.general'))
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('code')
                            ->label(__('master.customer.fields.code'))
                            ->required()
                            ->maxLength(30)
                            ->dehydrateStateUsing(fn (?string $state): ?string => $state === null ? null : mb_strtoupper(trim($state)))
                            ->rule(fn (?Model $record): UniqueCompanyCode => new UniqueCompanyCode(Customer::class, $record)),
                        TextInput::make('name')
                            ->label(__('master.customer.fields.name'))
                            ->required()
                            ->maxLength(200),
                        TextInput::make('npwp')
                            ->label(__('master.customer.fields.npwp'))
                            ->maxLength(30),
                        TextInput::make('nik')
                            ->label(__('master.customer.fields.nik'))
                            ->maxLength(30),
                        TextInput::make('phone')
                            ->label(__('master.customer.fields.phone'))
                            ->tel()
                            ->maxLength(30),
                        TextInput::make('email')
                            ->label(__('master.customer.fields.email'))
                            ->email()
                            ->maxLength(150),
                        Textarea::make('address')
                            ->label(__('master.customer.fields.address'))
                            ->rows(2)
                            ->columnSpanFull(),
                        Toggle::make('is_active')
                            ->label(__('master.customer.fields.is_active'))
                            ->default(true),
                    ]),
                Section::make(__('master.customer.sections.terms'))
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        MoneyInput::make('credit_limit')
                            ->label(__('master.customer.fields.credit_limit'))
                            ->helperText(__('master.customer.credit_limit_help')),
                        TextInput::make('payment_term_days')
                            ->label(__('master.customer.fields.payment_term_days'))
                            ->integer()
                            ->minValue(0)
                            ->maxValue(3650)
                            ->default(0),
                        Toggle::make('is_pkp')
                            ->label(__('master.customer.fields.is_pkp'))
                            ->helperText(__('master.customer.pkp_help')),
                        AccountOverrideFields::select('receivable_account_id', 'receivable_account_id', __('master.customer.fields.receivable_account'))
                            ->helperText(__('master.customer.receivable_help')),
                        Textarea::make('notes')
                            ->label(__('master.customer.fields.notes'))
                            ->rows(2)
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
