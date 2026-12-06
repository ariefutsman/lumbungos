<?php

declare(strict_types=1);

namespace App\Domain\CashBank\Actions;

use App\Domain\CashBank\Models\CashTransaction;
use App\Domain\CashBank\Services\CashDocumentRules;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Hapus draft kas masuk/keluar/transfer. Dokumen posted final (void di Fase 8).
 */
final class DeleteCashTransactionAction
{
    public function __construct(private readonly CashDocumentRules $rules) {}

    public function execute(User $actor, CashTransaction $transaction): void
    {
        DB::transaction(function () use ($actor, $transaction): void {
            $transaction = $this->rules->lockDraft($transaction);

            foreach ($transaction->branchIds() as $branchId) {
                $this->rules->ensureBranch($actor, $branchId);
            }

            $transaction->lines()->delete();
            $transaction->taxes()->delete();
            $transaction->delete();
        });
    }
}
