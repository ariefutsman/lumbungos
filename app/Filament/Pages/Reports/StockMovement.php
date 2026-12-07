<?php

declare(strict_types=1);

namespace App\Filament\Pages\Reports;

use App\Domain\Reporting\Reports\StockMovementReport;
use Filament\Schemas\Schema;

class StockMovement extends ReportPage
{
    protected static ?string $slug = 'laporan/pergerakan-stok';

    protected static ?int $navigationSort = 42;

    public static function reportClass(): string
    {
        return StockMovementReport::class;
    }

    protected function defaultFilters(): array
    {
        return ['from' => $this->today()->startOfMonth()->toDateString(), 'until' => $this->today()->toDateString(), 'warehouse_id' => null];
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('filters')->columns(4)->components([
            ...static::rangeFields(),
            static::warehouseField(),
        ]);
    }
}
