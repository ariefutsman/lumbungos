<?php

declare(strict_types=1);

namespace App\Filament\Resources\Suppliers\Schemas;

use App\Domain\Purchasing\Models\Supplier;
use App\Filament\Support\UniqueCompanyCode;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;

class SupplierForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('code')
                            ->label(__('master.supplier.fields.code'))
                            ->required()
                            ->maxLength(30)
                            ->dehydrateStateUsing(fn (?string $state): ?string => $state === null ? null : mb_strtoupper(trim($state)))
                            ->rule(fn (?Model $record): UniqueCompanyCode => new UniqueCompanyCode(Supplier::class, $record)),
                        TextInput::make('name')
                            ->label(__('master.supplier.fields.name'))
                            ->required()
                            ->maxLength(200),
                        TextInput::make('npwp')
                            ->label(__('master.supplier.fields.npwp'))
                            ->maxLength(30),
                        TextInput::make('contact_person')
                            ->label(__('master.supplier.fields.contact_person'))
                            ->maxLength(150),
                        TextInput::make('phone')
                            ->label(__('master.supplier.fields.phone'))
                            ->tel()
                            ->maxLength(30),
                        TextInput::make('email')
                            ->label(__('master.supplier.fields.email'))
                            ->email()
                            ->maxLength(150),
                        Textarea::make('address')
                            ->label(__('master.supplier.fields.address'))
                            ->rows(2)
                            ->columnSpanFull(),
                        TextInput::make('payment_term_days')
                            ->label(__('master.supplier.fields.payment_term_days'))
                            ->integer()
                            ->minValue(0)
                            ->maxValue(3650)
                            ->default(0),
                        Toggle::make('is_pkp')
                            ->label(__('master.supplier.fields.is_pkp'))
                            ->helperText(__('master.supplier.pkp_help')),
                        Toggle::make('is_active')
                            ->label(__('master.supplier.fields.is_active'))
                            ->default(true),
                        Textarea::make('notes')
                            ->label(__('master.supplier.fields.notes'))
                            ->rows(2)
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
