<?php

declare(strict_types=1);

namespace App\Filament\Resources\FiscalYears;

use App\Domain\Period\Enums\PeriodStatus;
use App\Domain\Period\Models\FiscalYear;
use App\Filament\Resources\FiscalYears\Pages\ListFiscalYears;
use App\Filament\Resources\FiscalYears\Pages\ViewFiscalYear;
use App\Filament\Resources\FiscalYears\RelationManagers\PeriodsRelationManager;
use App\Filament\Resources\Journals\JournalResource;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Tahun buku & periode (PRD 11.1). Tutup/buka periode dikerjakan di Fase 10.
 */
class FiscalYearResource extends Resource
{
    protected static ?string $model = FiscalYear::class;

    protected static ?string $slug = 'tahun-buku';

    protected static ?int $navigationSort = 40;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getNavigationGroup(): ?string
    {
        return __('app.navigation.settings');
    }

    public static function getModelLabel(): string
    {
        return __('accounting.fiscal_year.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('accounting.fiscal_year.plural');
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->columns(4)
                ->columnSpanFull()
                ->description(__('accounting.fiscal_year.close_note'))
                ->schema([
                    TextEntry::make('name')->label(__('accounting.fiscal_year.fields.name')),
                    TextEntry::make('starts_on')->label(__('accounting.fiscal_year.fields.starts_on'))->date('d/m/Y'),
                    TextEntry::make('ends_on')->label(__('accounting.fiscal_year.fields.ends_on'))->date('d/m/Y'),
                    TextEntry::make('status')
                        ->label(__('accounting.fiscal_year.fields.status'))
                        ->badge()
                        ->formatStateUsing(fn (PeriodStatus $state): string => $state->label())
                        ->color(fn (PeriodStatus $state): string => $state->color()),
                    TextEntry::make('closer.name')->label(__('accounting.fiscal_year.closed_by'))->placeholder('–'),
                    TextEntry::make('closed_at')->label(__('accounting.fiscal_year.closed_at'))->dateTime('d/m/Y H:i')->placeholder('–'),
                    TextEntry::make('closingJournal.number')
                        ->label(__('accounting.fiscal_year.closing_journal'))
                        ->placeholder('–')
                        ->url(fn (FiscalYear $record): ?string => $record->closing_journal_id === null ? null : JournalResource::getUrl('view', ['record' => $record->closing_journal_id])),
                    TextEntry::make('reopen_reason')->label(__('accounting.fiscal_year.reopen_reason'))->placeholder('–'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->withCount('periods'))
            ->defaultSort('starts_on', 'desc')
            ->columns([
                TextColumn::make('name')->label(__('accounting.fiscal_year.fields.name')),
                TextColumn::make('starts_on')->label(__('accounting.fiscal_year.fields.starts_on'))->date('d/m/Y'),
                TextColumn::make('ends_on')->label(__('accounting.fiscal_year.fields.ends_on'))->date('d/m/Y'),
                TextColumn::make('periods_count')->label(__('accounting.fiscal_year.fields.periods_count'))->alignEnd(),
                TextColumn::make('status')
                    ->label(__('accounting.fiscal_year.fields.status'))
                    ->badge()
                    ->formatStateUsing(fn (PeriodStatus $state): string => $state->label())
                    ->color(fn (PeriodStatus $state): string => $state->color()),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            PeriodsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListFiscalYears::route('/'),
            'view' => ViewFiscalYear::route('/{record}'),
        ];
    }
}
