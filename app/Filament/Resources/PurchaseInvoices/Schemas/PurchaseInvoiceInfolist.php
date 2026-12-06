<?php

declare(strict_types=1);

namespace App\Filament\Resources\PurchaseInvoices\Schemas;

use App\Domain\Purchasing\Enums\PurchaseInvoiceKind;
use App\Domain\Purchasing\Models\PurchaseInvoice;
use App\Domain\Purchasing\Models\PurchaseInvoiceLine;
use App\Domain\Purchasing\Models\PurchaseReturn;
use App\Domain\Sales\Enums\SalesDocumentStatus;
use App\Domain\Sales\Models\PaymentAllocation;
use App\Filament\Resources\Concerns\PurchaseDocumentInfolist;
use App\Filament\Resources\PurchaseInvoices\Tables\PurchaseInvoicesTable;
use App\Support\Formatting\Rupiah;
use App\Support\Quantity\Decimal;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

class PurchaseInvoiceInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columns(4)
                    ->columnSpanFull()
                    ->schema([
                        ...PurchaseDocumentInfolist::header(),
                        TextEntry::make('reference')
                            ->label(__('purchasing.fields.reference'))
                            ->placeholder('–'),
                        TextEntry::make('warehouse.name')
                            ->label(__('sales.fields.warehouse'))
                            ->placeholder('–')
                            ->visible(fn (PurchaseInvoice $record): bool => $record->kind !== PurchaseInvoiceKind::Opening),
                        TextEntry::make('branch.name')
                            ->label(__('sales.fields.branch'))
                            ->visible(fn (PurchaseInvoice $record): bool => $record->kind === PurchaseInvoiceKind::Opening),
                        TextEntry::make('due_date')
                            ->label(__('sales.fields.due_date'))
                            ->date('d/m/Y')
                            ->color(fn (PurchaseInvoice $record): ?string => $record->isOverdue() ? 'danger' : null),
                        TextEntry::make('payment_status')
                            ->label(__('sales.fields.payment_status'))
                            ->badge()
                            ->state(fn (PurchaseInvoice $record): string => PurchaseInvoicesTable::paymentLabel($record))
                            ->color(fn (PurchaseInvoice $record): string => $record->isOverdue() ? 'danger' : $record->payment_status->color())
                            ->visible(fn (PurchaseInvoice $record): bool => $record->isPosted()),
                        TextEntry::make('tax_invoice_number')
                            ->label(__('sales.fields.tax_invoice_number'))
                            ->state(fn (PurchaseInvoice $record): string => $record->tax_invoice_number.($record->tax_invoice_date === null ? '' : ' · '.$record->tax_invoice_date->format('d/m/Y')))
                            ->visible(fn (PurchaseInvoice $record): bool => filled($record->tax_invoice_number)),
                        TextEntry::make('vat_capitalized')
                            ->hiddenLabel()
                            ->state(__('purchasing.fields.vat_capitalized'))
                            ->color('gray')
                            ->columnSpan(2)
                            ->visible(fn (PurchaseInvoice $record): bool => $record->vat_capitalized),
                        ...PurchaseDocumentInfolist::footer(),
                    ]),
                Section::make(__('sales.fields.lines'))
                    ->columnSpanFull()
                    ->visible(fn (PurchaseInvoice $record): bool => $record->kind !== PurchaseInvoiceKind::Opening)
                    ->schema([
                        View::make('filament.inventory.document-lines')
                            ->viewData(fn (PurchaseInvoice $record): array => self::linesData($record)),
                    ]),
                Grid::make(['default' => 1, 'lg' => 5])
                    ->columnSpanFull()
                    ->schema([
                        Section::make(__('sales.fields.payment_history'))
                            ->columnSpan(['lg' => 3])
                            ->visible(fn (PurchaseInvoice $record): bool => $record->isPosted())
                            ->schema([
                                View::make('filament.inventory.document-lines')
                                    ->viewData(fn (PurchaseInvoice $record): array => self::historyData($record)),
                            ]),
                        Section::make(__('sales.fields.total'))
                            ->columnSpan(['lg' => 2])
                            ->schema([
                                View::make('filament.sales.totals')
                                    ->viewData(fn (PurchaseInvoice $record): array => ['rows' => self::totals($record)]),
                            ]),
                    ]),
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function linesData(PurchaseInvoice $record): array
    {
        $lines = $record->lines()->with(['product', 'unit', 'debitAccount'])->get();
        $hasDiscount = $lines->contains(fn (PurchaseInvoiceLine $line): bool => ! $line->discount->isZero());
        $hasCost = $record->additional_cost->isPositive() || $record->vat_capitalized;

        return [
            'compact' => true,
            'columns' => array_filter([
                'product' => ['label' => __('sales.fields.product')],
                'quantity' => ['label' => __('sales.fields.quantity'), 'numeric' => true],
                'unit' => ['label' => __('sales.fields.unit')],
                'price' => ['label' => __('sales.fields.unit_price'), 'numeric' => true],
                'discount' => $hasDiscount ? ['label' => __('sales.fields.discount_total'), 'numeric' => true] : null,
                'amount' => ['label' => __('sales.fields.amount'), 'numeric' => true],
                'cost' => $hasCost ? ['label' => __('purchasing.fields.cost_amount'), 'numeric' => true] : null,
                'account' => ! $record->isDraft() ? ['label' => __('purchasing.fields.debit_account')] : null,
            ]),
            'rows' => $lines->map(fn (PurchaseInvoiceLine $line): array => [
                'product' => $line->product?->label().(filled($line->notes) ? ' — '.$line->notes : ''),
                'quantity' => Decimal::display((string) $line->quantity),
                'unit' => $line->unit?->code,
                'price' => Rupiah::display($line->unit_price),
                'discount' => $line->discount->isZero() ? '–' : Rupiah::display($line->discount),
                'amount' => Rupiah::display($line->amount),
                'cost' => Rupiah::display($line->cost_amount),
                'account' => $line->debitAccount?->code,
            ])->all(),
        ];
    }

    /**
     * Riwayat pembayaran, alokasi uang muka, dan retur yang mengurangi utang faktur ini.
     *
     * @return array<string, mixed>
     */
    private static function historyData(PurchaseInvoice $record): array
    {
        $allocations = $record->allocations()->where('is_posted', true)->with(['payment', 'purchaseReturn'])->get()
            ->map(fn (PaymentAllocation $allocation): array => [
                'date' => $allocation->date,
                'number' => $allocation->payment?->number ?? $allocation->purchaseReturn?->number,
                'description' => __('sales.allocation_kind.'.$allocation->kind->value),
                'amount' => Rupiah::display($allocation->amount),
            ]);

        $returns = $record->returns()->where('status', SalesDocumentStatus::Posted->value)->get()
            ->filter(fn (PurchaseReturn $return): bool => $return->debited_to_invoice->isPositive())
            ->map(fn (PurchaseReturn $return): array => [
                'date' => $return->date,
                'number' => $return->number,
                'description' => __('purchasing.return.label'),
                'amount' => Rupiah::display($return->debited_to_invoice),
            ]);

        return [
            'compact' => true,
            'columns' => [
                'date' => ['label' => __('sales.fields.date')],
                'number' => ['label' => __('sales.fields.number')],
                'description' => ['label' => __('sales.fields.description')],
                'amount' => ['label' => __('sales.fields.amount'), 'numeric' => true],
            ],
            'rows' => $allocations->concat($returns)->sortBy('date')->map(fn (array $row): array => [...$row, 'date' => $row['date']->format('d/m/Y')])->values()->all(),
        ];
    }

    /**
     * @return list<array{label: string, value: string, strong?: bool}>
     */
    public static function totals(PurchaseInvoice $record): array
    {
        if ($record->kind === PurchaseInvoiceKind::Opening) {
            $rows = [['label' => __('purchasing.fields.payable'), 'value' => Rupiah::display($record->payable), 'strong' => true]];
        } else {
            $rows = PurchaseInvoiceForm::summary(
                array_combine(PurchaseInvoice::MONEY, array_map(fn (string $key) => $record->{$key}, PurchaseInvoice::MONEY)),
                $record->vat_rate_id === null ? null : (string) $record->vatRate?->effectiveRateLabel(),
                $record->withholding_rate_id === null ? null : (string) $record->withholdingRate?->effectiveRateLabel(),
            );
        }

        if ($record->isPosted()) {
            $rows[] = ['label' => __('sales.fields.amount_paid'), 'value' => Rupiah::display($record->amount_paid)];

            if ($record->amount_returned->isPositive()) {
                $rows[] = ['label' => __('sales.fields.amount_returned'), 'value' => Rupiah::display($record->amount_returned)];
            }

            $rows[] = ['label' => __('purchasing.fields.amount_due'), 'value' => Rupiah::display($record->amount_due), 'strong' => true];
        }

        return $rows;
    }
}
