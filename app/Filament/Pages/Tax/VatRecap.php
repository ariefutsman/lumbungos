<?php

declare(strict_types=1);

namespace App\Filament\Pages\Tax;

use App\Domain\Reporting\Reports\VatRecapReport;
use App\Filament\Pages\Reports\ReportPage;
use Filament\Schemas\Schema;

class VatRecap extends ReportPage
{
    protected static ?string $slug = 'pajak/rekap-ppn';

    protected static ?int $navigationSort = 20;

    public static function reportClass(): string
    {
        return VatRecapReport::class;
    }

    public static function getNavigationGroup(): ?string
    {
        return __('app.navigation.tax');
    }

    protected function defaultFilters(): array
    {
        return ['from' => $this->today()->startOfYear()->toDateString(), 'until' => $this->today()->toDateString(), 'branch_id' => null];
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('filters')->columns(4)->components([
            ...static::rangeFields(),
            static::branchField(),
        ]);
    }
}
