<?php

declare(strict_types=1);

namespace App\Filament\Resources\FiscalYears\Pages;

use App\Filament\Pages\Accounting\ClosingPage;
use App\Filament\Resources\FiscalYears\FiscalYearResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;

class ViewFiscalYear extends ViewRecord
{
    protected static string $resource = FiscalYearResource::class;

    /**
     * @return list<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('closing')
                ->label(__('accounting.fiscal_year.open_closing_page'))
                ->icon('heroicon-o-lock-closed')
                ->url(ClosingPage::getUrl()),
        ];
    }
}
