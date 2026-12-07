<?php

declare(strict_types=1);

namespace App\Filament\Pages\Reports;

use App\Domain\Reporting\Reports\EquityChangesReport;
use App\Domain\Reporting\Services\FinancialStatementService;
use Filament\Schemas\Schema;

class EquityChanges extends ReportPage
{
    protected static ?string $slug = 'laporan/perubahan-ekuitas';

    protected static ?int $navigationSort = 24;

    public static function reportClass(): string
    {
        return EquityChangesReport::class;
    }

    protected function defaultFilters(): array
    {
        return ['from' => app(FinancialStatementService::class)->fiscalYearStart($this->today())->toDateString(), 'until' => $this->today()->toDateString(), 'branch_id' => null];
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('filters')->columns(4)->components([
            ...static::rangeFields(),
            static::branchField(),
        ]);
    }
}
