<?php

declare(strict_types=1);

namespace App\Filament\Resources\Units;

use App\Domain\Inventory\Actions\DeleteUnitAction;
use App\Domain\Inventory\Actions\SaveUnitAction;
use App\Domain\Inventory\Models\Unit;
use App\Filament\Resources\Units\Pages\ManageUnits;
use App\Filament\Support\DomainAction;
use App\Filament\Support\UniqueCompanyCode;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class UnitResource extends Resource
{
    protected static ?string $model = Unit::class;

    protected static ?string $slug = 'satuan';

    protected static ?int $navigationSort = 30;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getNavigationGroup(): ?string
    {
        return __('app.navigation.inventory');
    }

    public static function getModelLabel(): string
    {
        return __('master.unit.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('master.unit.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('code')
                ->label(__('master.unit.fields.code'))
                ->required()
                ->maxLength(20)
                ->dehydrateStateUsing(fn (?string $state): ?string => $state === null ? null : mb_strtoupper(trim($state)))
                ->rule(fn (?Model $record): UniqueCompanyCode => new UniqueCompanyCode(Unit::class, $record)),
            TextInput::make('name')
                ->label(__('master.unit.fields.name'))
                ->required()
                ->maxLength(50),
            Toggle::make('is_active')
                ->label(__('master.unit.fields.is_active'))
                ->default(true),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('code')
            ->columns([
                TextColumn::make('code')
                    ->label(__('master.unit.fields.code'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('name')
                    ->label(__('master.unit.fields.name'))
                    ->searchable(),
                IconColumn::make('is_active')
                    ->label(__('master.unit.fields.is_active'))
                    ->boolean(),
            ])
            ->recordActions([
                EditAction::make()
                    ->using(fn (Unit $record, array $data): Unit => DomainAction::run(fn () => app(SaveUnitAction::class)->execute($data, $record))),
                DeleteAction::make()
                    ->using(fn (Unit $record): bool => DomainAction::run(function () use ($record): bool {
                        app(DeleteUnitAction::class)->execute($record);

                        return true;
                    })),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageUnits::route('/'),
        ];
    }
}
