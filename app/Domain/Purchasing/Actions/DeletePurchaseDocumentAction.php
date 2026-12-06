<?php

declare(strict_types=1);

namespace App\Domain\Purchasing\Actions;

use App\Domain\Purchasing\Models\PurchaseInvoice;
use App\Domain\Purchasing\Models\PurchaseReturn;
use App\Domain\Purchasing\Models\SupplierPayment;
use App\Domain\Purchasing\Services\PurchaseDocumentRules;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Hanya draft yang boleh dihapus; dokumen posted di-void di Fase 8.
 */
final class DeletePurchaseDocumentAction
{
    public function __construct(private readonly PurchaseDocumentRules $rules) {}

    public function execute(User $actor, PurchaseInvoice|PurchaseReturn|SupplierPayment $document): void
    {
        DB::transaction(function () use ($actor, $document): void {
            $document = $this->rules->lockDraft($document);
            $this->rules->ensureBranch($actor, $document->branch_id);

            if ($document instanceof SupplierPayment) {
                $document->allocations()->delete();
            } else {
                $document->lines()->delete();
            }

            $document->delete();
        });
    }
}
