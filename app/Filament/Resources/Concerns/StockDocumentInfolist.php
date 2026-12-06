<?php

declare(strict_types=1);

namespace App\Filament\Resources\Concerns;

use App\Domain\Inventory\Enums\StockDocumentStatus;
use App\Domain\Inventory\Models\StockAdjustment;
use App\Domain\Inventory\Models\StockOpname;
use App\Domain\Inventory\Models\StockTransfer;
use App\Domain\Tenancy\Enums\Permission;
use App\Filament\Resources\Journals\JournalResource;
use App\Filament\Support\VoidInfoEntries;
use Filament\Infolists\Components\TextEntry;

/**
 * Entri header yang sama untuk semua dokumen persediaan.
 */
final class StockDocumentInfolist
{
    /**
     * @return list<TextEntry>
     */
    public static function header(): array
    {
        return [
            TextEntry::make('number')
                ->label(__('inventory.fields.number'))
                ->state(fn (StockAdjustment|StockTransfer|StockOpname $record): string => $record->displayNumber()),
            TextEntry::make('date')
                ->label(__('inventory.fields.date'))
                ->date('d/m/Y'),
            TextEntry::make('status')
                ->label(__('inventory.fields.status'))
                ->badge()
                ->formatStateUsing(fn (StockDocumentStatus $state): string => $state->label())
                ->color(fn (StockDocumentStatus $state): string => $state->color()),
        ];
    }

    /**
     * @return list<TextEntry>
     */
    public static function footer(): array
    {
        return [
            TextEntry::make('notes')
                ->label(__('inventory.fields.notes'))
                ->placeholder('–')
                ->columnSpan(2),
            TextEntry::make('journal.number')
                ->label(__('inventory.fields.journal'))
                ->placeholder(__('inventory.fields.no_journal'))
                ->url(fn (StockAdjustment|StockTransfer|StockOpname $record): ?string => $record->journal_id !== null && (auth()->user()?->can(Permission::JournalView->value) ?? false)
                    ? JournalResource::getUrl('view', ['record' => $record->journal_id])
                    : null)
                ->visible(fn (StockAdjustment|StockTransfer|StockOpname $record): bool => ! $record->isDraft()),
            TextEntry::make('posted_at')
                ->label(__('inventory.fields.posted_at'))
                ->dateTime('d/m/Y H:i')
                ->visible(fn (StockAdjustment|StockTransfer|StockOpname $record): bool => ! $record->isDraft()),
            TextEntry::make('poster.name')
                ->label(__('inventory.fields.posted_by'))
                ->visible(fn (StockAdjustment|StockTransfer|StockOpname $record): bool => ! $record->isDraft()),
            ...VoidInfoEntries::make(),
        ];
    }
}
