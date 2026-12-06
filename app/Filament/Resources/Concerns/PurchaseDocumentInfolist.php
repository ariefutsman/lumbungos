<?php

declare(strict_types=1);

namespace App\Filament\Resources\Concerns;

use App\Domain\Purchasing\Models\PurchaseInvoice;
use App\Domain\Purchasing\Models\PurchaseReturn;
use App\Domain\Purchasing\Models\SupplierPayment;
use App\Domain\Sales\Enums\SalesDocumentStatus;
use App\Domain\Tenancy\Enums\Permission;
use App\Filament\Resources\Journals\JournalResource;
use App\Filament\Support\VoidInfoEntries;
use Filament\Infolists\Components\TextEntry;

/**
 * Entri header & kaki yang sama untuk semua dokumen pembelian.
 */
final class PurchaseDocumentInfolist
{
    /**
     * @return list<TextEntry>
     */
    public static function header(): array
    {
        return [
            TextEntry::make('number')
                ->label(__('sales.fields.number'))
                ->state(fn (PurchaseInvoice|PurchaseReturn|SupplierPayment $record): string => $record->displayNumber()),
            TextEntry::make('date')
                ->label(__('sales.fields.date'))
                ->date('d/m/Y'),
            TextEntry::make('status')
                ->label(__('sales.fields.status'))
                ->badge()
                ->formatStateUsing(fn (SalesDocumentStatus $state): string => $state->label())
                ->color(fn (SalesDocumentStatus $state): string => $state->color()),
            TextEntry::make('supplier.name')
                ->label(__('purchasing.fields.supplier')),
        ];
    }

    /**
     * @return list<TextEntry>
     */
    public static function footer(): array
    {
        return [
            TextEntry::make('notes')
                ->label(__('sales.fields.notes'))
                ->placeholder('–')
                ->columnSpan(2),
            TextEntry::make('journal.number')
                ->label(__('sales.fields.journal'))
                ->placeholder(__('sales.fields.no_journal'))
                ->url(fn (PurchaseInvoice|PurchaseReturn|SupplierPayment $record): ?string => $record->journal_id !== null && (auth()->user()?->can(Permission::JournalView->value) ?? false)
                    ? JournalResource::getUrl('view', ['record' => $record->journal_id])
                    : null)
                ->visible(fn (PurchaseInvoice|PurchaseReturn|SupplierPayment $record): bool => ! $record->isDraft()),
            TextEntry::make('posted_at')
                ->label(__('sales.fields.posted_at'))
                ->dateTime('d/m/Y H:i')
                ->visible(fn (PurchaseInvoice|PurchaseReturn|SupplierPayment $record): bool => ! $record->isDraft()),
            TextEntry::make('poster.name')
                ->label(__('sales.fields.posted_by'))
                ->visible(fn (PurchaseInvoice|PurchaseReturn|SupplierPayment $record): bool => ! $record->isDraft()),
            ...VoidInfoEntries::make(),
        ];
    }
}
