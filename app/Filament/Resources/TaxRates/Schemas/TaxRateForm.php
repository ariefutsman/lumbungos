<?php

declare(strict_types=1);

namespace App\Filament\Resources\TaxRates\Schemas;

use App\Domain\Tax\Enums\TaxType;
use App\Domain\Tax\Models\TaxRate;
use App\Filament\Support\AccountOverrideFields;
use App\Filament\Support\UniqueCompanyCode;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;

class TaxRateForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->description(__('tax.verify_note'))
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('code')
                            ->label(__('tax.rate.fields.code'))
                            ->required()
                            ->maxLength(30)
                            ->dehydrateStateUsing(fn (?string $state): ?string => $state === null ? null : mb_strtoupper(trim($state)))
                            ->rule(fn (?Model $record): UniqueCompanyCode => new UniqueCompanyCode(TaxRate::class, $record)),
                        TextInput::make('name')
                            ->label(__('tax.rate.fields.name'))
                            ->required()
                            ->maxLength(150),
                        Select::make('type')
                            ->label(__('tax.rate.fields.type'))
                            ->options(TaxType::options())
                            ->required()
                            ->native(false),
                        TextInput::make('rate')
                            ->label(__('tax.rate.fields.rate'))
                            ->suffix('%')
                            ->inputMode('decimal')
                            ->required()
                            ->rule('regex:/^\d{1,3}(\.\d{1,4})?$/')
                            ->formatStateUsing(fn (mixed $state): ?string => $state === null ? null : rtrim(rtrim((string) $state, '0'), '.'))
                            ->dehydrateStateUsing(fn (mixed $state): ?string => blank($state) ? null : trim((string) $state)),
                        TextInput::make('dpp_multiplier_numerator')
                            ->label(__('tax.rate.fields.dpp_multiplier_numerator'))
                            ->integer()
                            ->minValue(1)
                            ->maxValue(1000)
                            ->default(1)
                            ->required(),
                        TextInput::make('dpp_multiplier_denominator')
                            ->label(__('tax.rate.fields.dpp_multiplier_denominator'))
                            ->helperText(__('tax.rate.multiplier_help'))
                            ->integer()
                            ->minValue(1)
                            ->maxValue(1000)
                            ->default(1)
                            ->required(),
                        AccountOverrideFields::select('account_id', 'tax_account_id', __('tax.rate.fields.account'))
                            ->helperText(__('tax.rate.account_help'))
                            ->columnSpanFull(),
                        DatePicker::make('valid_from')
                            ->label(__('tax.rate.fields.valid_from'))
                            ->helperText(__('tax.rate.validity_help')),
                        DatePicker::make('valid_until')
                            ->label(__('tax.rate.fields.valid_until'))
                            ->afterOrEqual('valid_from'),
                        Toggle::make('is_active')
                            ->label(__('tax.rate.fields.is_active'))
                            ->default(true),
                        Textarea::make('description')
                            ->label(__('tax.rate.fields.description'))
                            ->rows(2)
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
