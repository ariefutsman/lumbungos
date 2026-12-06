<?php

declare(strict_types=1);

namespace App\Filament\Resources\StockAdjustments\Schemas;

use App\Domain\Inventory\Enums\StockAdjustmentKind;
use App\Domain\Inventory\Enums\StockDirection;
use App\Domain\Inventory\Models\StockAdjustment;
use App\Domain\Inventory\Models\StockAdjustmentLine;
use App\Filament\Resources\Concerns\StockDocumentInfolist;
use App\Support\Formatting\Rupiah;
use App\Support\Money\Money;
use App\Support\Quantity\Decimal;
use Brick\Math\RoundingMode;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

class StockAdjustmentInfolist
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
                        TextEntry::make('warehouse.name')
                            ->label(__('inventory.fields.warehouse')),
                        ...StockDocumentInfolist::footer(),
                    ]),
                Section::make(__('inventory.fields.lines'))
                    ->columnSpanFull()
                    ->schema([
                        View::make('filament.inventory.document-lines')
                            ->viewData(fn (StockAdjustment $record): array => self::linesData($record)),
                    ]),
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function linesData(StockAdjustment $record): array
    {
        $lines = $record->lines()->with(['product', 'unit'])->get();
        $opening = $record->kind === StockAdjustmentKind::Opening;

        $columns = array_filter([
            'product' => ['label' => __('inventory.fields.product')],
            'direction' => $opening ? null : ['label' => __('inventory.fields.direction')],
            'quantity' => ['label' => __('inventory.fields.quantity'), 'numeric' => true],
            'unit' => ['label' => __('inventory.fields.unit')],
            'unit_cost' => ['label' => __('inventory.fields.unit_cost'), 'numeric' => true],
            'notes' => ['label' => __('inventory.fields.line_notes')],
            'total' => ['label' => __('inventory.fields.value'), 'numeric' => true],
        ]);

        return [
            'columns' => $columns,
            'rows' => $lines->map(fn (StockAdjustmentLine $line): array => [
                'product' => $line->product?->label(),
                'direction' => $line->direction->label(),
                'quantity' => Decimal::display((string) $line->quantity),
                'unit' => $line->unit?->code,
                'unit_cost' => $line->unit_cost !== null
                    ? Rupiah::display(Money::of(Decimal::of((string) $line->unit_cost)->toScale(2, RoundingMode::HalfUp)))
                    : ($line->direction === StockDirection::In ? __('inventory.fields.average_cost') : '–'),
                'notes' => $line->notes,
                'total' => $line->total_cost === null ? '–' : ($line->direction === StockDirection::Out ? '−' : '').Rupiah::display($line->total_cost),
            ])->all(),
            'total' => ! $record->isDraft() ? Rupiah::display(Money::sum($lines->map(fn (StockAdjustmentLine $line): Money => $line->direction === StockDirection::Out ? $line->total_cost->negated() : $line->total_cost))) : null,
        ];
    }
}
