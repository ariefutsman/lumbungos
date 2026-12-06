<?php

declare(strict_types=1);

namespace App\Filament\Resources\StockOpnames\Schemas;

use App\Domain\Inventory\Models\StockOpname;
use App\Domain\Inventory\Models\StockOpnameLine;
use App\Filament\Resources\Concerns\StockDocumentInfolist;
use App\Support\Formatting\Rupiah;
use App\Support\Money\Money;
use App\Support\Quantity\Decimal;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

class StockOpnameInfolist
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
                    ->description(fn (StockOpname $record): ?string => $record->isDraft() ? __('inventory.opname.draft_note') : null)
                    ->columnSpanFull()
                    ->schema([
                        View::make('filament.inventory.document-lines')
                            ->viewData(fn (StockOpname $record): array => self::linesData($record)),
                    ]),
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function linesData(StockOpname $record): array
    {
        $lines = $record->lines()->with('product.baseUnit')->get();

        return [
            'columns' => [
                'product' => ['label' => __('inventory.fields.product')],
                'unit' => ['label' => __('inventory.fields.unit')],
                'system' => ['label' => __('inventory.fields.system_quantity'), 'numeric' => true],
                'physical' => ['label' => __('inventory.fields.physical_quantity'), 'numeric' => true],
                'difference' => ['label' => __('inventory.fields.difference'), 'numeric' => true],
                'notes' => ['label' => __('inventory.fields.line_notes')],
                'total' => ['label' => __('inventory.fields.value'), 'numeric' => true],
            ],
            'rows' => $lines->map(fn (StockOpnameLine $line): array => [
                'product' => $line->product?->label(),
                'unit' => $line->product?->baseUnit?->code,
                'system' => Decimal::display((string) $line->system_quantity),
                'physical' => Decimal::display((string) $line->physical_quantity),
                'difference' => $line->difference === null ? '–' : Decimal::display((string) $line->difference),
                'notes' => $line->notes,
                'total' => $line->total_cost === null ? '–' : Rupiah::display(Money::of((string) $line->total_cost)),
            ])->all(),
            'total' => ! $record->isDraft() ? Rupiah::display(Money::sum($lines->map(fn (StockOpnameLine $line): Money => Money::of((string) ($line->total_cost ?? '0'))))) : null,
        ];
    }
}
