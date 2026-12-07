<?php

declare(strict_types=1);

namespace App\Filament\Pages\Reports;

use App\Domain\CashBank\Models\CashBankAccount;
use App\Domain\Reporting\Reports\DailyCashReport;
use Filament\Forms\Components\Select;
use Filament\Schemas\Schema;

class DailyCash extends ReportPage
{
    protected static ?string $slug = 'laporan/kas-harian';

    protected static ?int $navigationSort = 50;

    public static function reportClass(): string
    {
        return DailyCashReport::class;
    }

    protected function defaultFilters(): array
    {
        return [...['from' => $this->today()->startOfMonth()->toDateString(), 'until' => $this->today()->toDateString(), 'branch_id' => null], 'cash_bank_account_id' => null];
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('filters')->columns(4)->components([
            ...static::rangeFields(),
            static::branchField(),
            Select::make('cash_bank_account_id')->label(__('reports.filters.cash_account'))->options(fn (): array => CashBankAccount::query()->accessibleBy(auth()->user())->with('account')->get()->mapWithKeys(fn ($cash): array => [$cash->id => $cash->account?->label()])->all())->placeholder(__('reports.filters.all_cash_accounts'))->live()->native(false),
        ]);
    }
}
