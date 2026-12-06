<?php

declare(strict_types=1);

namespace App\Filament\Resources\PurchaseReturns\Schemas;

use App\Domain\Purchasing\Models\PurchaseReturn;
use App\Domain\Purchasing\Models\PurchaseReturnLine;
use App\Filament\Resources\Concerns\PurchaseDocumentInfolist;
use App\Filament\Resources\PurchaseInvoices\PurchaseInvoiceResource;
use App\Support\Formatting\Rupiah;
use App\Support\Quantity\Decimal;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

class PurchaseReturnInfolist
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
                        TextEntry::make('invoice.number')
                            ->label(__('sales.fields.source_invoice'))
                            ->url(fn (PurchaseReturn $record): ?string => $record->invoice !== null && (auth()->user()?->can('view', $record->invoice) ?? false)
                                ? PurchaseInvoiceResource::getUrl('view', ['record' => $record->purchase_invoice_id])
                                : null),
                        TextEntry::make('warehouse.name')
                            ->label(__('sales.fields.warehouse'))
                            ->placeholder('–'),
                        ...PurchaseDocumentInfolist::footer(),
                    ]),
                Section::make(__('sales.fields.lines'))
                    ->columnSpanFull()
                    ->schema([
                        View::make('filament.inventory.document-lines')
                            ->viewData(fn (PurchaseReturn $record): array => self::linesData($record)),
                    ]),
                Section::make(__('sales.fields.total'))
                    ->columnSpanFull()
                    ->schema([
                        View::make('filament.sales.totals')
                            ->viewData(fn (PurchaseReturn $record): array => ['rows' => self::totals($record)]),
                    ]),
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function linesData(PurchaseReturn $record): array
    {
        return [
            'compact' => true,
            'columns' => array_filter([
                'product' => ['label' => __('sales.fields.product')],
                'quantity' => ['label' => __('sales.fields.quantity'), 'numeric' => true],
                'unit' => ['label' => __('sales.fields.unit')],
                'notes' => ['label' => __('sales.fields.line_notes')],
                'dpp' => ['label' => __('sales.fields.dpp'), 'numeric' => true],
                'vat' => ['label' => __('sales.fields.vat'), 'numeric' => true],
                'cost' => ! $record->isDraft() ? ['label' => __('purchasing.fields.cost_amount'), 'numeric' => true] : null,
            ]),
            'rows' => $record->lines()->with(['product', 'unit'])->get()->map(fn (PurchaseReturnLine $line): array => [
                'product' => $line->product?->label(),
                'quantity' => Decimal::display((string) $line->quantity),
                'unit' => $line->unit?->code,
                'notes' => $line->notes,
                'dpp' => Rupiah::display($line->dpp),
                'vat' => Rupiah::display($line->vat),
                'cost' => $line->cost_amount === null ? '–' : Rupiah::display($line->cost_amount),
            ])->all(),
        ];
    }

    /**
     * @return list<array{label: string, value: string, strong?: bool}>
     */
    private static function totals(PurchaseReturn $record): array
    {
        $rows = [
            ['label' => __('sales.fields.dpp'), 'value' => Rupiah::display($record->dpp)],
            ['label' => __('sales.fields.vat'), 'value' => Rupiah::display($record->vat)],
            ['label' => __('sales.fields.total'), 'value' => Rupiah::display($record->total), 'strong' => true],
        ];

        if ($record->isPosted()) {
            $rows[] = ['label' => __('purchasing.fields.debited_to_invoice'), 'value' => Rupiah::display($record->debited_to_invoice)];
            $rows[] = ['label' => __('purchasing.fields.debited_to_deposit'), 'value' => Rupiah::display($record->debited_to_deposit)];

            if ($record->debited_to_deposit->isPositive()) {
                $rows[] = ['label' => __('purchasing.deposit.remaining'), 'value' => Rupiah::display($record->deposit_remaining), 'strong' => true];
            }
        }

        return $rows;
    }
}
