<?php

declare(strict_types=1);

namespace App\Filament\Pages\Tax;

use App\Domain\Reporting\Reports\TaxInvoiceListReport;
use App\Filament\Pages\Reports\ReportPage;
use Filament\Schemas\Schema;

class TaxInvoiceList extends ReportPage
{
    protected static ?string $slug = 'pajak/faktur-pajak';

    protected static ?int $navigationSort = 21;

    public static function reportClass(): string
    {
        return TaxInvoiceListReport::class;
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
