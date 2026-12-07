<?php

declare(strict_types=1);

namespace App\Filament\Pages\Tax;

use App\Domain\Period\Models\FiscalYear;
use App\Domain\Reporting\Reports\PphFinalUmkmRecapReport;
use App\Filament\Pages\Reports\ReportPage;
use Filament\Forms\Components\Select;
use Filament\Schemas\Schema;

class PphFinalUmkmRecap extends ReportPage
{
    protected static ?string $slug = 'pajak/rekap-pph-final';

    protected static ?int $navigationSort = 23;

    public static function reportClass(): string
    {
        return PphFinalUmkmRecapReport::class;
    }

    public static function getNavigationGroup(): ?string
    {
        return __('app.navigation.tax');
    }

    protected function defaultFilters(): array
    {
        return ['fiscal_year_id' => null, 'branch_id' => null];
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('filters')->columns(4)->components([
            Select::make('fiscal_year_id')->label(__('reports.filters.fiscal_year'))->options(fn (): array => FiscalYear::query()->orderByDesc('starts_on')->pluck('name', 'id')->all())->placeholder('—')->live()->native(false),
            static::branchField(),
        ]);
    }
}
