<?php

declare(strict_types=1);

namespace App\Filament\Pages\Reports;

use App\Domain\Reporting\Reports\BalanceSheetReport;
use Filament\Schemas\Schema;

class BalanceSheet extends ReportPage
{
    protected static ?string $slug = 'laporan/neraca';

    protected static ?int $navigationSort = 22;

    public static function reportClass(): string
    {
        return BalanceSheetReport::class;
    }

    protected function defaultFilters(): array
    {
        return ['as_of' => $this->today()->toDateString(), 'branch_id' => null];
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('filters')->columns(4)->components([
            static::dateField('as_of', __('accounting.reports.filters.as_of')),
            static::branchField(),
        ]);
    }
}
