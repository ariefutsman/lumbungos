<?php

declare(strict_types=1);

namespace App\Filament\Pages\Tenancy;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Tenancy\EditTenantProfile;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;

class EditCompanyProfile extends EditTenantProfile
{
    protected static ?string $slug = 'profil';

    public static function getLabel(): string
    {
        return __('app.company.profile');
    }

    public static function canView(Model $tenant): bool
    {
        return auth()->user()?->can('update', $tenant) ?? false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label(__('app.company.fields.name'))
                            ->required()
                            ->maxLength(150),
                        TextInput::make('legal_name')
                            ->label(__('app.company.fields.legal_name'))
                            ->maxLength(150),
                        TextInput::make('npwp')
                            ->label(__('app.company.fields.npwp'))
                            ->maxLength(32),
                        TextInput::make('phone')
                            ->label(__('app.company.fields.phone'))
                            ->tel()
                            ->maxLength(32),
                        TextInput::make('email')
                            ->label(__('app.company.fields.email'))
                            ->email()
                            ->maxLength(150),
                        Select::make('timezone')
                            ->label(__('app.company.fields.timezone'))
                            ->options([
                                'Asia/Jakarta' => 'WIB (Asia/Jakarta)',
                                'Asia/Makassar' => 'WITA (Asia/Makassar)',
                                'Asia/Jayapura' => 'WIT (Asia/Jayapura)',
                            ])
                            ->required()
                            ->native(false),
                        Textarea::make('address')
                            ->label(__('app.company.fields.address'))
                            ->rows(3)
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
