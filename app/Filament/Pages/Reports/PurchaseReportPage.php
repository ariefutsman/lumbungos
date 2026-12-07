<?php

declare(strict_types=1);

namespace App\Filament\Pages\Reports;

use App\Domain\Reporting\Reports\PurchaseReport;
use Filament\Forms\Components\Select;
use Filament\Schemas\Schema;

class PurchaseReportPage extends ReportPage
{
    protected static ?string $slug = 'laporan/pembelian';

    protected static ?int $navigationSort = 31;

    public static function reportClass(): string
    {
        return PurchaseReport::class;
    }

    protected function defaultFilters(): array
    {
        return [...['from' => $this->today()->startOfMonth()->toDateString(), 'until' => $this->today()->toDateString(), 'branch_id' => null], 'group' => 'monthly'];
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('filters')->columns(4)->components([
            ...static::rangeFields(),
            static::branchField(),
            Select::make('group')->label(__('reports.filters.group'))->options(fn (): array => app(PurchaseReport::class)->groups())->selectablePlaceholder(false)->live()->native(false),
        ]);
    }
}
