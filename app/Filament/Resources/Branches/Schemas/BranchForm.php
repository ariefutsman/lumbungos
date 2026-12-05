<?php

declare(strict_types=1);

namespace App\Filament\Resources\Branches\Schemas;

use App\Domain\Tenancy\Models\Branch;
use App\Filament\Support\UniqueCompanyCode;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;

class BranchForm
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
                            ->label(__('app.branch.fields.code'))
                            ->helperText(__('app.branch.code_help'))
                            ->required()
                            ->maxLength(20)
                            ->regex('/^[A-Za-z0-9-]+$/')
                            ->dehydrateStateUsing(fn (?string $state): ?string => $state === null ? null : mb_strtoupper(trim($state)))
                            ->rule(fn (?Model $record): UniqueCompanyCode => new UniqueCompanyCode(Branch::class, $record)),
                        TextInput::make('name')
                            ->label(__('app.branch.fields.name'))
                            ->required()
                            ->maxLength(150),
                        TextInput::make('phone')
                            ->label(__('app.branch.fields.phone'))
                            ->tel()
                            ->maxLength(32),
                        TextInput::make('npwp')
                            ->label(__('app.branch.fields.npwp'))
                            ->maxLength(32),
                        Textarea::make('address')
                            ->label(__('app.branch.fields.address'))
                            ->rows(3)
                            ->columnSpanFull(),
                        Toggle::make('is_active')
                            ->label(__('app.branch.fields.is_active'))
                            ->default(true),
                    ]),
            ]);
    }
}
