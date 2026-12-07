<?php

declare(strict_types=1);

namespace App\Filament\Pages\Reports;

use App\Domain\Reporting\Reports\BelowMinimumStockReport;
use Filament\Schemas\Schema;

class BelowMinimumStock extends ReportPage
{
    protected static ?string $slug = 'laporan/stok-minimum';

    protected static ?int $navigationSort = 41;

    public static function reportClass(): string
    {
        return BelowMinimumStockReport::class;
    }

    protected function defaultFilters(): array
    {
        return ['warehouse_id' => null];
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('filters')->columns(4)->components([
            static::warehouseField(),
        ]);
    }
}
