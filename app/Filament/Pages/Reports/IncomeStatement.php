<?php

declare(strict_types=1);

namespace App\Filament\Pages\Reports;

use App\Domain\Reporting\Reports\IncomeStatementReport;
use App\Domain\Reporting\Services\FinancialStatementService;
use Filament\Schemas\Schema;

class IncomeStatement extends ReportPage
{
    protected static ?string $slug = 'laporan/laba-rugi';

    protected static ?int $navigationSort = 21;

    public static function reportClass(): string
    {
        return IncomeStatementReport::class;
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
