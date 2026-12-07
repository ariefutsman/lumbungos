<?php

declare(strict_types=1);

namespace App\Filament\Pages\Tax;

use App\Domain\Reporting\Reports\WithholdingRecapReport;
use App\Filament\Pages\Reports\ReportPage;
use Filament\Schemas\Schema;

class WithholdingRecap extends ReportPage
{
    protected static ?string $slug = 'pajak/rekap-pph';

    protected static ?int $navigationSort = 22;

    public static function reportClass(): string
    {
        return WithholdingRecapReport::class;
    }

    public static function getNavigationGroup(): ?string
    {
        return __('app.navigation.tax');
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
