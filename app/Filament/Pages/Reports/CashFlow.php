<?php

declare(strict_types=1);

namespace App\Filament\Pages\Reports;

use App\Domain\Reporting\Reports\CashFlowReport;
use Filament\Schemas\Schema;

class CashFlow extends ReportPage
{
    protected static ?string $slug = 'laporan/arus-kas';

    protected static ?int $navigationSort = 23;

    public static function reportClass(): string
    {
        return CashFlowReport::class;
    }

    protected function defaultFilters(): array
    {
        return ['from' => $this->today()->startOfMonth()->toDateString(), 'until' => $this->today()->toDateString(), 'branch_id' => null];
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('filters')->columns(4)->components([
            ...static::rangeFields(),
            static::branchField(),
        ]);
    }
}
