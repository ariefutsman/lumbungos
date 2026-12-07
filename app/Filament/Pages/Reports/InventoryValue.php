<?php

declare(strict_types=1);

namespace App\Filament\Pages\Reports;

use App\Domain\Reporting\Reports\InventoryValueReport;
use Filament\Schemas\Schema;

class InventoryValue extends ReportPage
{
    protected static ?string $slug = 'laporan/nilai-persediaan';

    protected static ?int $navigationSort = 40;

    public static function reportClass(): string
    {
        return InventoryValueReport::class;
    }

    protected function defaultFilters(): array
    {
        return ['as_of' => $this->today()->toDateString(), 'warehouse_id' => null];
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('filters')->columns(4)->components([
            static::dateField('as_of', __('accounting.reports.filters.as_of')),
            static::warehouseField(),
        ]);
    }
}
