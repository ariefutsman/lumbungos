<?php

declare(strict_types=1);

namespace App\Filament\Resources\Journals\Schemas;

use App\Domain\Accounting\Enums\JournalOrigin;
use App\Domain\Accounting\Enums\JournalStatus;
use App\Domain\Accounting\Models\Journal;
use App\Filament\Resources\Journals\JournalResource;
use App\Support\Formatting\Rupiah;
use App\Support\Money\Money;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

class JournalInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columns(4)
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('number')
                            ->label(__('accounting.journal.fields.number'))
                            ->placeholder(__('accounting.journal.draft_number')),
                        TextEntry::make('date')
                            ->label(__('accounting.journal.fields.date'))
                            ->date('d/m/Y'),
                        TextEntry::make('branch.name')
                            ->label(__('accounting.journal.fields.branch')),
                        TextEntry::make('status')
                            ->label(__('accounting.journal.fields.status'))
                            ->badge()
                            ->formatStateUsing(fn (JournalStatus $state): string => $state->label())
                            ->color(fn (JournalStatus $state): string => $state->color()),
                        TextEntry::make('description')
                            ->label(__('accounting.journal.fields.description'))
                            ->columnSpan(2),
                        TextEntry::make('reference')
                            ->label(__('accounting.journal.fields.reference'))
                            ->placeholder('–'),
                        TextEntry::make('origin')
                            ->label(__('accounting.journal.fields.origin'))
                            ->formatStateUsing(fn (JournalOrigin $state): string => $state->label()),
                        TextEntry::make('posted_at')
                            ->label(__('accounting.journal.fields.posted_at'))
                            ->dateTime('d/m/Y H:i')
                            ->visible(fn (Journal $record): bool => $record->posted_at !== null),
                        TextEntry::make('poster.name')
                            ->label(__('accounting.journal.fields.posted_by'))
                            ->visible(fn (Journal $record): bool => $record->posted_at !== null),
                        TextEntry::make('reversedJournal.number')
                            ->label(__('accounting.journal.fields.reversed_journal'))
                            ->url(fn (Journal $record): ?string => $record->reversed_journal_id ? JournalResource::getUrl('view', ['record' => $record->reversed_journal_id]) : null)
                            ->visible(fn (Journal $record): bool => $record->reversed_journal_id !== null),
                        TextEntry::make('reversal.number')
                            ->label(__('accounting.journal.fields.reversal'))
                            ->url(fn (Journal $record): ?string => $record->reversal ? JournalResource::getUrl('view', ['record' => $record->reversal]) : null)
                            ->visible(fn (Journal $record): bool => $record->isVoid()),
                        TextEntry::make('void_reason')
                            ->label(__('accounting.journal.fields.void_reason'))
                            ->visible(fn (Journal $record): bool => $record->isVoid())
                            ->columnSpan(2),
                    ]),
                Section::make(__('accounting.journal.fields.lines'))
                    ->columnSpanFull()
                    ->schema([
                        View::make('filament.accounting.journal-lines')
                            ->viewData(fn (Journal $record): array => self::linesData($record)),
                    ]),
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function linesData(Journal $record): array
    {
        $lines = $record->lines()->with('account')->get();

        return [
            'lines' => $lines->map(fn ($line): array => [
                'account' => $line->account?->label() ?? '–',
                'memo' => $line->memo,
                'debit' => $line->debit->isZero() ? '' : Rupiah::display($line->debit),
                'credit' => $line->credit->isZero() ? '' : Rupiah::display($line->credit),
            ])->all(),
            'totalDebit' => Rupiah::display(Money::sum($lines->map(fn ($line): Money => $line->debit))),
            'totalCredit' => Rupiah::display(Money::sum($lines->map(fn ($line): Money => $line->credit))),
        ];
    }
}
