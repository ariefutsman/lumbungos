<?php

declare(strict_types=1);

namespace App\Filament\Resources\SalesInvoices\Schemas;

use App\Domain\Sales\Enums\SalesDocumentStatus;
use App\Domain\Sales\Enums\SalesInvoiceKind;
use App\Domain\Sales\Models\PaymentAllocation;
use App\Domain\Sales\Models\SalesInvoice;
use App\Domain\Sales\Models\SalesInvoiceLine;
use App\Domain\Sales\Models\SalesReturn;
use App\Filament\Resources\Concerns\SalesDocumentInfolist;
use App\Filament\Resources\SalesInvoices\Tables\SalesInvoicesTable;
use App\Support\Formatting\Rupiah;
use App\Support\Quantity\Decimal;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

class SalesInvoiceInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columns(4)
                    ->columnSpanFull()
                    ->schema([
                        ...SalesDocumentInfolist::header(),
                        TextEntry::make('kind')
                            ->label(__('sales.fields.kind'))
                            ->formatStateUsing(fn (SalesInvoiceKind $state): string => $state->label()),
                        TextEntry::make('warehouse.name')
                            ->label(__('sales.fields.warehouse'))
                            ->placeholder('–'),
                        TextEntry::make('due_date')
                            ->label(__('sales.fields.due_date'))
                            ->date('d/m/Y')
                            ->color(fn (SalesInvoice $record): ?string => $record->isOverdue() ? 'danger' : null),
                        TextEntry::make('payment_status')
                            ->label(__('sales.fields.payment_status'))
                            ->badge()
                            ->state(fn (SalesInvoice $record): string => SalesInvoicesTable::paymentLabel($record))
                            ->color(fn (SalesInvoice $record): string => $record->isOverdue() ? 'danger' : $record->payment_status->color())
                            ->visible(fn (SalesInvoice $record): bool => $record->isPosted()),
                        TextEntry::make('cashBankAccount.account.name')
                            ->label(__('sales.fields.cash_bank_account'))
                            ->visible(fn (SalesInvoice $record): bool => $record->kind === SalesInvoiceKind::Cash),
                        TextEntry::make('reference')
                            ->label(__('sales.fields.reference'))
                            ->placeholder('–'),
                        TextEntry::make('tax_invoice_number')
                            ->label(__('sales.fields.tax_invoice_number'))
                            ->visible(fn (SalesInvoice $record): bool => filled($record->tax_invoice_number)),
                        ...SalesDocumentInfolist::footer(),
                    ]),
                Section::make(__('sales.fields.lines'))
                    ->columnSpanFull()
                    ->visible(fn (SalesInvoice $record): bool => $record->kind !== SalesInvoiceKind::Opening)
                    ->schema([
                        View::make('filament.inventory.document-lines')
                            ->viewData(fn (SalesInvoice $record): array => self::linesData($record)),
                    ]),
                Grid::make(['default' => 1, 'lg' => 5])
                    ->columnSpanFull()
                    ->schema([
                        Section::make(__('sales.fields.payment_history'))
                            ->columnSpan(['lg' => 3])
                            ->visible(fn (SalesInvoice $record): bool => $record->isPosted() && $record->kind !== SalesInvoiceKind::Cash)
                            ->schema([
                                View::make('filament.inventory.document-lines')
                                    ->viewData(fn (SalesInvoice $record): array => self::historyData($record)),
                            ]),
                        Section::make(__('sales.fields.total'))
                            ->columnSpan(['lg' => 2])
                            ->schema([
                                View::make('filament.sales.totals')
                                    ->viewData(fn (SalesInvoice $record): array => ['rows' => self::totals($record)]),
                            ]),
                    ]),
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function linesData(SalesInvoice $record): array
    {
        return [
            'columns' => [
                'product' => ['label' => __('sales.fields.product')],
                'quantity' => ['label' => __('sales.fields.quantity'), 'numeric' => true],
                'unit' => ['label' => __('sales.fields.unit')],
                'price' => ['label' => __('sales.fields.unit_price'), 'numeric' => true],
                'discount' => ['label' => __('sales.fields.discount_total'), 'numeric' => true],
                'notes' => ['label' => __('sales.fields.line_notes')],
                'amount' => ['label' => __('sales.fields.amount'), 'numeric' => true],
            ],
            'rows' => $record->lines()->with(['product', 'unit'])->get()->map(fn (SalesInvoiceLine $line): array => [
                'product' => $line->product?->label(),
                'quantity' => Decimal::display((string) $line->quantity),
                'unit' => $line->unit?->code,
                'price' => Rupiah::display($line->unit_price),
                'discount' => $line->discount->isZero() ? '–' : Rupiah::display($line->discount),
                'notes' => $line->notes,
                'amount' => Rupiah::display($line->amount),
            ])->all(),
        ];
    }

    /**
     * Riwayat pelunasan, alokasi uang muka, dan retur yang mengurangi piutang faktur ini.
     *
     * @return array<string, mixed>
     */
    private static function historyData(SalesInvoice $record): array
    {
        $allocations = $record->allocations()->where('is_posted', true)->with(['payment', 'salesReturn'])->get()
            ->map(fn (PaymentAllocation $allocation): array => [
                'date' => $allocation->date,
                'number' => $allocation->payment?->number ?? $allocation->salesReturn?->number,
                'description' => __('sales.allocation_kind.'.$allocation->kind->value),
                'withholding' => $allocation->withholding->isZero() ? '–' : Rupiah::display($allocation->withholding),
                'amount' => Rupiah::display($allocation->amount),
            ]);

        $returns = $record->returns()->where('status', SalesDocumentStatus::Posted->value)->get()
            ->filter(fn (SalesReturn $return): bool => $return->credited_to_invoice->isPositive())
            ->map(fn (SalesReturn $return): array => [
                'date' => $return->date,
                'number' => $return->number,
                'description' => __('sales.return.label'),
                'withholding' => '–',
                'amount' => Rupiah::display($return->credited_to_invoice),
            ]);

        $rows = $allocations->concat($returns);

        return [
            'compact' => true,
            'columns' => array_filter([
                'date' => ['label' => __('sales.fields.date')],
                'number' => ['label' => __('sales.fields.number')],
                'description' => ['label' => __('sales.fields.description')],
                'withholding' => $rows->contains(fn (array $row): bool => $row['withholding'] !== '–') ? ['label' => __('sales.fields.withholding'), 'numeric' => true] : null,
                'amount' => ['label' => __('sales.fields.amount'), 'numeric' => true],
            ]),
            'rows' => $rows->sortBy('date')->map(fn (array $row): array => [...$row, 'date' => $row['date']->format('d/m/Y')])->values()->all(),
        ];
    }

    /**
     * @return list<array{label: string, value: string, strong?: bool}>
     */
    public static function totals(SalesInvoice $record): array
    {
        $rows = [];

        if ($record->kind !== SalesInvoiceKind::Opening) {
            $rows[] = ['label' => __('sales.fields.subtotal'), 'value' => Rupiah::display($record->subtotal)];
            $discount = $record->line_discount->plus($record->document_discount);

            if (! $discount->isZero()) {
                $rows[] = ['label' => __('sales.fields.discount_total'), 'value' => '−'.Rupiah::display($discount)];
            }

            $rows[] = ['label' => __('sales.fields.dpp'), 'value' => Rupiah::display($record->dpp)];

            if ($record->vat_rate_id !== null) {
                $rows[] = ['label' => __('sales.fields.vat').' ('.$record->vatRate?->effectiveRateLabel().')', 'value' => Rupiah::display($record->vat)];
            }
        }

        $rows[] = ['label' => __('sales.fields.total'), 'value' => Rupiah::display($record->total), 'strong' => true];

        if ($record->withholding_rate_id !== null) {
            $rows[] = ['label' => __('sales.fields.withholding').' ('.$record->withholdingRate?->effectiveRateLabel().')', 'value' => '−'.Rupiah::display($record->withholding)];
        }

        if ($record->isPosted()) {
            $rows[] = ['label' => __('sales.fields.amount_paid'), 'value' => Rupiah::display($record->amount_paid)];

            if ($record->amount_returned->isPositive()) {
                $rows[] = ['label' => __('sales.fields.amount_returned'), 'value' => Rupiah::display($record->amount_returned)];
            }

            $rows[] = ['label' => __('sales.fields.amount_due'), 'value' => Rupiah::display($record->amount_due), 'strong' => true];
        }

        return $rows;
    }
}
