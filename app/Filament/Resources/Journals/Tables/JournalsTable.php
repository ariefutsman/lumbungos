<?php

declare(strict_types=1);

namespace App\Filament\Resources\Journals\Tables;

use App\Domain\Accounting\Enums\JournalOrigin;
use App\Domain\Accounting\Enums\JournalStatus;
use App\Filament\Support\BranchOptions;
use App\Filament\Support\MoneyColumn;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class JournalsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('branch'))
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('date')->orderByDesc('id'))
            ->columns([
                TextColumn::make('date')
                    ->label(__('accounting.journal.fields.date'))
                    ->date('d/m/Y')
                    ->sortable(),
                TextColumn::make('number')
                    ->label(__('accounting.journal.fields.number'))
                    ->placeholder(__('accounting.journal.draft_number'))
                    ->searchable(),
                TextColumn::make('branch.code')
                    ->label(__('accounting.journal.fields.branch')),
                TextColumn::make('description')
                    ->label(__('accounting.journal.fields.description'))
                    ->limit(60)
                    ->searchable()
                    ->wrap(),
                TextColumn::make('origin')
                    ->label(__('accounting.journal.fields.origin'))
                    ->formatStateUsing(fn (JournalOrigin $state): string => $state->label())
                    ->toggleable(),
                MoneyColumn::make('total_amount')
                    ->label(__('accounting.journal.fields.total')),
                TextColumn::make('status')
                    ->label(__('accounting.journal.fields.status'))
                    ->badge()
                    ->formatStateUsing(fn (JournalStatus $state): string => $state->label())
                    ->color(fn (JournalStatus $state): string => $state->color()),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('accounting.journal.fields.status'))
                    ->options(JournalStatus::options()),
                SelectFilter::make('origin')
                    ->label(__('accounting.journal.fields.origin'))
                    ->options(JournalOrigin::options()),
                SelectFilter::make('branch_id')
                    ->label(__('accounting.journal.fields.branch'))
                    ->options(fn (): array => BranchOptions::forCurrentUser(activeOnly: false)),
                Filter::make('date')
                    ->schema([
                        DatePicker::make('from')->label(__('accounting.journal.fields.date_from'))->native(false)->displayFormat('d/m/Y'),
                        DatePicker::make('until')->label(__('accounting.journal.fields.date_until'))->native(false)->displayFormat('d/m/Y'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $query, string $date) => $query->whereDate('date', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $query, string $date) => $query->whereDate('date', '<=', $date))),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }
}
