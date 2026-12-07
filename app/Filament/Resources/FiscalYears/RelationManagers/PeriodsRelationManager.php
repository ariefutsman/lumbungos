<?php

declare(strict_types=1);

namespace App\Filament\Resources\FiscalYears\RelationManagers;

use App\Domain\Period\Enums\PeriodStatus;
use App\Domain\Period\Models\Period;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class PeriodsRelationManager extends RelationManager
{
    protected static string $relationship = 'periods';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('accounting.fiscal_year.periods');
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('number')
            ->paginated(false)
            ->columns([
                TextColumn::make('number')->label(__('accounting.fiscal_year.fields.number')),
                TextColumn::make('period')
                    ->label(__('accounting.fiscal_year.fields.period'))
                    ->state(fn (Period $record): string => $record->label()),
                TextColumn::make('starts_on')->label(__('accounting.fiscal_year.fields.starts_on'))->date('d/m/Y'),
                TextColumn::make('ends_on')->label(__('accounting.fiscal_year.fields.ends_on'))->date('d/m/Y'),
                TextColumn::make('status')
                    ->label(__('accounting.fiscal_year.fields.status'))
                    ->badge()
                    ->formatStateUsing(fn (PeriodStatus $state): string => $state->label())
                    ->color(fn (PeriodStatus $state): string => $state->color()),
                TextColumn::make('closer.name')->label(__('accounting.fiscal_year.closed_by'))->placeholder('–'),
                TextColumn::make('closed_at')->label(__('accounting.fiscal_year.closed_at'))->dateTime('d/m/Y H:i')->placeholder('–'),
                TextColumn::make('reopen_reason')->label(__('accounting.fiscal_year.reopen_reason'))->placeholder('–')->wrap(),
            ]);
    }
}
