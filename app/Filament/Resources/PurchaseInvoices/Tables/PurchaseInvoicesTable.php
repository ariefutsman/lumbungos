<?php

declare(strict_types=1);

namespace App\Filament\Resources\PurchaseInvoices\Tables;

use App\Domain\Purchasing\Models\PurchaseInvoice;
use App\Domain\Sales\Enums\PaymentStatus;
use App\Domain\Sales\Enums\SalesDocumentStatus;
use App\Filament\Support\MoneyColumn;
use App\Filament\Support\PurchaseOptions;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class PurchaseInvoicesTable
{
    public static function configure(Table $table, bool $opening = false): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['supplier', 'branch']))
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('date')->orderByDesc('id'))
            ->columns([
                TextColumn::make('date')
                    ->label(__('sales.fields.date'))
                    ->date('d/m/Y')
                    ->sortable(),
                TextColumn::make('number')
                    ->label(__('sales.fields.number'))
                    ->placeholder(__('sales.status.draft'))
                    ->description(fn (PurchaseInvoice $record): ?string => $record->reference)
                    ->searchable(query: fn (Builder $query, string $search) => $query->where(fn (Builder $inner) => $inner
                        ->where('number', 'ilike', "%{$search}%")
                        ->orWhere('reference', 'ilike', "%{$search}%")
                        ->orWhereHas('supplier', fn (Builder $supplier) => $supplier->where('name', 'ilike', "%{$search}%")))),
                TextColumn::make('supplier.name')
                    ->label(__('purchasing.fields.supplier'))
                    ->wrap(),
                TextColumn::make('due_date')
                    ->label(__('sales.fields.due_date'))
                    ->date('d/m/Y')
                    ->color(fn (PurchaseInvoice $record): ?string => $record->isOverdue() ? 'danger' : null)
                    ->sortable(),
                MoneyColumn::make('payable')
                    ->label(__('purchasing.fields.payable')),
                MoneyColumn::make('amount_due')
                    ->label(__('purchasing.fields.amount_due')),
                TextColumn::make('payment_status')
                    ->label(__('sales.fields.payment_status'))
                    ->badge()
                    ->state(fn (PurchaseInvoice $record): ?string => $record->isPosted() ? self::paymentLabel($record) : null)
                    ->color(fn (PurchaseInvoice $record): string => $record->isOverdue() ? 'danger' : $record->payment_status->color())
                    ->placeholder('–'),
                TextColumn::make('status')
                    ->label(__('sales.fields.status'))
                    ->badge()
                    ->formatStateUsing(fn (SalesDocumentStatus $state): string => $state->label())
                    ->color(fn (SalesDocumentStatus $state): string => $state->color()),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('sales.fields.status'))
                    ->options(SalesDocumentStatus::options()),
                SelectFilter::make('payment_status')
                    ->label(__('sales.fields.payment_status'))
                    ->options(PaymentStatus::options()),
                Filter::make('overdue')
                    ->label(__('sales.fields.overdue_only'))
                    ->toggle()
                    ->query(fn (Builder $query) => $query->where('status', SalesDocumentStatus::Posted->value)
                        ->where('payment_status', '!=', PaymentStatus::Paid->value)
                        ->where('due_date', '<', now()->toDateString())),
                SelectFilter::make('supplier_id')
                    ->label(__('purchasing.fields.supplier'))
                    ->options(fn (): array => PurchaseOptions::suppliers(activeOnly: false))
                    ->searchable(),
            ])
            ->emptyStateHeading(__($opening ? 'purchasing.opening.empty' : 'purchasing.invoice.empty'))
            ->recordActions([
                ViewAction::make(),
            ]);
    }

    public static function paymentLabel(PurchaseInvoice $record): string
    {
        return $record->isOverdue() ? __('sales.payment_status.overdue') : $record->payment_status->label();
    }
}
