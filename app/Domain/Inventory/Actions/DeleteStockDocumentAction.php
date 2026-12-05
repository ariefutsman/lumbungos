<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Actions;

use App\Domain\Inventory\Models\StockAdjustment;
use App\Domain\Inventory\Models\StockOpname;
use App\Domain\Inventory\Models\StockTransfer;
use App\Domain\Inventory\Services\StockDocumentRules;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Hanya draft yang boleh dihapus; dokumen posted bersifat final sampai fitur void di Fase 8 (D-045).
 */
final class DeleteStockDocumentAction
{
    public function __construct(private readonly StockDocumentRules $rules) {}

    public function execute(User $actor, StockAdjustment|StockTransfer|StockOpname $document): void
    {
        DB::transaction(function () use ($actor, $document): void {
            $document = $this->rules->lockDraft($document);
            $this->rules->warehouse($actor, $document->warehouse_id);
            $document->lines()->delete();
            $document->delete();
        });
    }
}
