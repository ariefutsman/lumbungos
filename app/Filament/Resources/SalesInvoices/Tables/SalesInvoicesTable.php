<?php

declare(strict_types=1);

namespace App\Filament\Resources\SalesInvoices\Tables;

use App\Domain\Sales\Enums\PaymentStatus;
use App\Domain\Sales\Enums\SalesDocumentStatus;
use App\Domain\Sales\Models\SalesInvoice;
use App\Filament\Support\MoneyColumn;
use App\Filament\Support\SalesOptions;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class SalesInvoicesTable
{
    public static function configure(Table $table, bool $opening = false): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['customer', 'branch']))
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('date')->orderByDesc('id'))
            ->columns(array_values(array_filter([
                TextColumn::make('date')
                    ->label(__('sales.fields.date'))
                    ->date('d/m/Y')
                    ->sortable(),
                TextColumn::make('number')
                    ->label(__('sales.fields.number'))
                    ->placeholder(__('sales.status.draft'))
                    ->description(fn (SalesInvoice $record): ?string => $opening ? $record->reference : $record->kind->label())
                    ->searchable(query: fn (Builder $query, string $search) => $query->where(fn (Builder $inner) => $inner
                        ->where('number', 'ilike', "%{$search}%")
                        ->orWhere('reference', 'ilike', "%{$search}%")
                        ->orWhereHas('customer', fn (Builder $customer) => $customer->where('name', 'ilike', "%{$search}%")))),
                TextColumn::make('customer.name')
                    ->label(__('sales.fields.customer'))
                    ->wrap(),
                TextColumn::make('due_date')
                    ->label(__('sales.fields.due_date'))
                    ->date('d/m/Y')
                    ->color(fn (SalesInvoice $record): ?string => $record->isOverdue() ? 'danger' : null)
                    ->sortable(),
                MoneyColumn::make('total')
                    ->label(__('sales.fields.total')),
                MoneyColumn::make('amount_due')
                    ->label(__('sales.fields.amount_due')),
                TextColumn::make('payment_status')
                    ->label(__('sales.fields.payment_status'))
                    ->badge()
                    ->state(fn (SalesInvoice $record): ?string => $record->isPosted() ? self::paymentLabel($record) : null)
                    ->color(fn (SalesInvoice $record): string => $record->isOverdue() ? 'danger' : $record->payment_status->color())
                    ->placeholder('–'),
                TextColumn::make('status')
                    ->label(__('sales.fields.status'))
                    ->badge()
                    ->formatStateUsing(fn (SalesDocumentStatus $state): string => $state->label())
                    ->color(fn (SalesDocumentStatus $state): string => $state->color()),
            ])))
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
                SelectFilter::make('customer_id')
                    ->label(__('sales.fields.customer'))
                    ->options(fn (): array => SalesOptions::customers(activeOnly: false))
                    ->searchable(),
            ])
            ->emptyStateHeading(__($opening ? 'sales.opening.empty' : 'sales.invoice.empty'))
            ->recordActions([
                ViewAction::make(),
            ]);
    }

    public static function paymentLabel(SalesInvoice $record): string
    {
        return $record->isOverdue() ? __('sales.payment_status.overdue') : $record->payment_status->label();
    }
}
