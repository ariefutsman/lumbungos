<?php

declare(strict_types=1);

namespace App\Filament\Resources\StockTransfers\Schemas;

use App\Domain\Inventory\Models\StockTransfer;
use App\Domain\Inventory\Models\StockTransferLine;
use App\Filament\Resources\Concerns\StockDocumentInfolist;
use App\Support\Formatting\Rupiah;
use App\Support\Money\Money;
use App\Support\Quantity\Decimal;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

class StockTransferInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columns(4)
                    ->columnSpanFull()
                    ->schema([
                        ...StockDocumentInfolist::header(),
                        TextEntry::make('route')
                            ->label(__('inventory.fields.route'))
                            ->state(fn (StockTransfer $record): string => "{$record->warehouse?->name} → {$record->toWarehouse?->name}"),
                        ...StockDocumentInfolist::footer(),
                    ]),
                Section::make(__('inventory.fields.lines'))
                    ->columnSpanFull()
                    ->schema([
                        View::make('filament.inventory.document-lines')
                            ->viewData(fn (StockTransfer $record): array => self::linesData($record)),
                    ]),
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function linesData(StockTransfer $record): array
    {
        $lines = $record->lines()->with(['product', 'unit'])->get();

        return [
            'columns' => [
                'product' => ['label' => __('inventory.fields.product')],
                'quantity' => ['label' => __('inventory.fields.quantity'), 'numeric' => true],
                'unit' => ['label' => __('inventory.fields.unit')],
                'notes' => ['label' => __('inventory.fields.line_notes')],
                'total' => ['label' => __('inventory.fields.value'), 'numeric' => true],
            ],
            'rows' => $lines->map(fn (StockTransferLine $line): array => [
                'product' => $line->product?->label(),
                'quantity' => Decimal::display((string) $line->quantity),
                'unit' => $line->unit?->code,
                'notes' => $line->notes,
                'total' => $line->total_cost === null ? '–' : Rupiah::display($line->total_cost),
            ])->all(),
            'total' => ! $record->isDraft() ? Rupiah::display(Money::sum($lines->map(fn (StockTransferLine $line): Money => $line->total_cost ?? Money::zero()))) : null,
        ];
    }
}
