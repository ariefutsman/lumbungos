<?php

declare(strict_types=1);

namespace App\Domain\Sales\Actions;

use App\Domain\Sales\Models\Payment;
use App\Domain\Sales\Models\SalesInvoice;
use App\Domain\Sales\Models\SalesReturn;
use App\Domain\Sales\Services\SalesDocumentRules;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Hanya draft yang boleh dihapus; dokumen posted di-void di Fase 8.
 */
final class DeleteSalesDocumentAction
{
    public function __construct(private readonly SalesDocumentRules $rules) {}

    public function execute(User $actor, SalesInvoice|SalesReturn|Payment $document): void
    {
        DB::transaction(function () use ($actor, $document): void {
            $document = $this->rules->lockDraft($document);
            $this->rules->ensureBranch($actor, $document->branch_id);

            if ($document instanceof Payment) {
                $document->allocations()->delete();
            } else {
                $document->lines()->delete();
            }

            $document->delete();
        });
    }
}
