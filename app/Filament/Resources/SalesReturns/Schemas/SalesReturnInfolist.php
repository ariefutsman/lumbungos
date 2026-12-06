<?php

declare(strict_types=1);

namespace App\Filament\Resources\SalesReturns\Schemas;

use App\Domain\Sales\Models\SalesReturn;
use App\Domain\Sales\Models\SalesReturnLine;
use App\Filament\Resources\Concerns\SalesDocumentInfolist;
use App\Filament\Resources\SalesInvoices\SalesInvoiceResource;
use App\Support\Formatting\Rupiah;
use App\Support\Quantity\Decimal;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

class SalesReturnInfolist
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
                        TextEntry::make('invoice.number')
                            ->label(__('sales.fields.source_invoice'))
                            ->url(fn (SalesReturn $record): ?string => $record->invoice !== null && (auth()->user()?->can('view', $record->invoice) ?? false)
                                ? SalesInvoiceResource::getUrl('view', ['record' => $record->sales_invoice_id])
                                : null),
                        TextEntry::make('warehouse.name')
                            ->label(__('sales.fields.warehouse'))
                            ->placeholder('–'),
                        ...SalesDocumentInfolist::footer(),
                    ]),
                Section::make(__('sales.fields.lines'))
                    ->columnSpanFull()
                    ->schema([
                        View::make('filament.inventory.document-lines')
                            ->viewData(fn (SalesReturn $record): array => self::linesData($record)),
                    ]),
                Section::make(__('sales.fields.total'))
                    ->columnSpanFull()
                    ->schema([
                        View::make('filament.sales.totals')
                            ->viewData(fn (SalesReturn $record): array => ['rows' => self::totals($record)]),
                    ]),
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function linesData(SalesReturn $record): array
    {
        return [
            'columns' => [
                'product' => ['label' => __('sales.fields.product')],
                'quantity' => ['label' => __('sales.fields.quantity'), 'numeric' => true],
                'unit' => ['label' => __('sales.fields.unit')],
                'notes' => ['label' => __('sales.fields.line_notes')],
                'dpp' => ['label' => __('sales.fields.dpp'), 'numeric' => true],
                'vat' => ['label' => __('sales.fields.vat'), 'numeric' => true],
            ],
            'rows' => $record->lines()->with(['product', 'unit'])->get()->map(fn (SalesReturnLine $line): array => [
                'product' => $line->product?->label(),
                'quantity' => Decimal::display((string) $line->quantity),
                'unit' => $line->unit?->code,
                'notes' => $line->notes,
                'dpp' => Rupiah::display($line->dpp),
                'vat' => Rupiah::display($line->vat),
            ])->all(),
        ];
    }

    /**
     * @return list<array{label: string, value: string, strong?: bool}>
     */
    private static function totals(SalesReturn $record): array
    {
        $rows = [
            ['label' => __('sales.fields.dpp'), 'value' => Rupiah::display($record->dpp)],
            ['label' => __('sales.fields.vat'), 'value' => Rupiah::display($record->vat)],
            ['label' => __('sales.fields.total'), 'value' => Rupiah::display($record->total), 'strong' => true],
        ];

        if ($record->isPosted()) {
            $rows[] = ['label' => __('sales.fields.credited_to_invoice'), 'value' => Rupiah::display($record->credited_to_invoice)];
            $rows[] = ['label' => __('sales.fields.credited_to_deposit'), 'value' => Rupiah::display($record->credited_to_deposit)];

            if ($record->credited_to_deposit->isPositive()) {
                $rows[] = ['label' => __('sales.deposit.remaining'), 'value' => Rupiah::display($record->deposit_remaining), 'strong' => true];
            }
        }

        return $rows;
    }
}
