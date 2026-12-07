<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Domain\Accounting\Models\Journal;
use App\Domain\CashBank\Models\CashBankAccount;
use App\Domain\Inventory\Enums\StockAdjustmentKind;
use App\Domain\Inventory\Models\StockAdjustment;
use App\Domain\Inventory\Models\StockOpname;
use App\Domain\Inventory\Models\StockTransfer;
use App\Filament\Pages\CashBank\BankReconciliationPage;
use App\Filament\Resources\Journals\JournalResource;
use App\Filament\Resources\OpeningStocks\OpeningStockResource;
use App\Filament\Resources\StockAdjustments\StockAdjustmentResource;
use App\Filament\Resources\StockOpnames\StockOpnameResource;
use App\Filament\Resources\StockTransfers\StockTransferResource;
use Illuminate\Database\Eloquent\Model;

/**
 * URL data yang disebut checklist tutup bulan (dokumen draft, jurnal, rekening bank); null bila tidak boleh dilihat.
 */
final class PeriodLinks
{
    public static function url(?Model $model): ?string
    {
        if ($model === null) {
            return null;
        }

        if ($model instanceof CashBankAccount) {
            return BankReconciliationPage::canAccess() ? BankReconciliationPage::getUrl() : null;
        }

        if (! (auth()->user()?->can('view', $model) ?? false)) {
            return null;
        }

        return match (true) {
            $model instanceof Journal => JournalResource::getUrl('view', ['record' => $model]),
            $model instanceof StockAdjustment => ($model->kind === StockAdjustmentKind::Opening ? OpeningStockResource::class : StockAdjustmentResource::class)::getUrl('view', ['record' => $model]),
            $model instanceof StockTransfer => StockTransferResource::getUrl('view', ['record' => $model]),
            $model instanceof StockOpname => StockOpnameResource::getUrl('view', ['record' => $model]),
            default => SalesDocumentLinks::url($model),
        };
    }
}
