<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Actions;

use App\Domain\Inventory\Models\StockAdjustment;
use App\Domain\Inventory\Models\StockOpname;
use App\Domain\Inventory\Models\StockTransfer;
use App\Domain\Shared\Services\DocumentVoider;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Void penyesuaian (termasuk saldo awal stok), transfer, dan opname posted (PRD 8, D-090).
 * Mutasi stok dibalik dengan nilai yang sama lalu biaya rata-rata dihitung ulang bila ada mutasi sesudahnya;
 * jurnal dokumen dibalik bertanggal sama. Pembalik barang masuk ditolak bila stoknya sudah terpakai.
 */
final class VoidStockDocumentAction
{
    public function __construct(private readonly DocumentVoider $voider) {}

    public function execute(User $actor, StockAdjustment|StockTransfer|StockOpname $document, ?string $reason): StockAdjustment|StockTransfer|StockOpname
    {
        $reason = $this->voider->reason($reason);

        return DB::transaction(function () use ($actor, $document, $reason): StockAdjustment|StockTransfer|StockOpname {
            $document = $this->voider->lockPosted($document);
            $this->voider->authorize($actor, [$document->branch_id, $document instanceof StockTransfer ? $document->to_branch_id : null]);
            $this->voider->ensureOpenPeriod($document->date);

            $this->voider->reverseStock($document);
            $this->voider->reverseJournals($document, $reason, $actor);
            $this->voider->markVoid($document, $reason, $actor);

            return $document->refresh();
        });
    }
}
