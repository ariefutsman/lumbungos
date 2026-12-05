<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources\Plans;

use App\Domain\Tenancy\Models\Plan;
use App\Filament\Platform\Resources\Plans\Pages\CreatePlan;
use App\Filament\Platform\Resources\Plans\Pages\EditPlan;
use App\Filament\Platform\Resources\Plans\Pages\ListPlans;
use App\Filament\Support\MoneyInput;
use App\Support\Formatting\Rupiah;
use App\Support\Money\Money;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PlanResource extends Resource
{
    protected static ?string $model = Plan::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?int $navigationSort = 20;

    public static function getModelLabel(): string
    {
        return __('app.plan.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('app.plan.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->columns(2)
                ->columnSpanFull()
                ->schema([
                    TextInput::make('code')
                        ->label(__('app.plan.fields.code'))
                        ->required()
                        ->maxLength(50)
                        ->alphaDash()
                        ->unique(ignoreRecord: true),
                    TextInput::make('name')
                        ->label(__('app.plan.fields.name'))
                        ->required()
                        ->maxLength(100),
                    MoneyInput::make('price')
                        ->label(__('app.plan.fields.price'))
                        ->required(),
                    TextInput::make('duration_days')
                        ->label(__('app.plan.fields.duration_days'))
                        ->integer()
                        ->minValue(1)
                        ->maxValue(3660)
                        ->default(30)
                        ->required(),
                    TextInput::make('max_branches')
                        ->label(__('app.plan.fields.max_branches'))
                        ->helperText(__('app.plan.unlimited_help'))
                        ->integer()
                        ->minValue(1),
                    TextInput::make('max_warehouses')
                        ->label(__('app.plan.fields.max_warehouses'))
                        ->helperText(__('app.plan.unlimited_help'))
                        ->integer()
                        ->minValue(1),
                    TextInput::make('max_users')
                        ->label(__('app.plan.fields.max_users'))
                        ->helperText(__('app.plan.unlimited_help'))
                        ->integer()
                        ->minValue(1),
                    TextInput::make('sort_order')
                        ->label(__('app.plan.fields.sort_order'))
                        ->integer()
                        ->default(0),
                    Textarea::make('description')
                        ->label(__('app.plan.fields.description'))
                        ->rows(2)
                        ->columnSpanFull(),
                    Toggle::make('is_trial')
                        ->label(__('app.plan.fields.is_trial')),
                    Toggle::make('is_active')
                        ->label(__('app.plan.fields.is_active'))
                        ->default(true),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $limit = fn (?int $state): string => $state === null ? __('app.plan.unlimited') : (string) $state;

        return $table
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('name')
                    ->label(__('app.plan.fields.name'))
                    ->description(fn (Plan $record): string => $record->code)
                    ->weight('semibold'),
                TextColumn::make('price')
                    ->label(__('app.plan.fields.price'))
                    ->formatStateUsing(fn (Money $state): string => Rupiah::display($state))
                    ->alignEnd(),
                TextColumn::make('duration_days')
                    ->label(__('app.plan.fields.duration_days'))
                    ->alignEnd(),
                TextColumn::make('max_branches')
                    ->label(__('app.plan.fields.max_branches'))
                    ->formatStateUsing($limit)
                    ->placeholder(__('app.plan.unlimited')),
                TextColumn::make('max_warehouses')
                    ->label(__('app.plan.fields.max_warehouses'))
                    ->formatStateUsing($limit)
                    ->placeholder(__('app.plan.unlimited')),
                TextColumn::make('max_users')
                    ->label(__('app.plan.fields.max_users'))
                    ->formatStateUsing($limit)
                    ->placeholder(__('app.plan.unlimited')),
                IconColumn::make('is_trial')
                    ->label(__('app.plan.fields.is_trial'))
                    ->boolean(),
                IconColumn::make('is_active')
                    ->label(__('app.plan.fields.is_active'))
                    ->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPlans::route('/'),
            'create' => CreatePlan::route('/create'),
            'edit' => EditPlan::route('/{record}/edit'),
        ];
    }
}
