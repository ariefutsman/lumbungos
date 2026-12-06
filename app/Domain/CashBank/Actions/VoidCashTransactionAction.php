<?php

declare(strict_types=1);

namespace App\Domain\CashBank\Actions;

use App\Domain\CashBank\Models\CashTransaction;
use App\Domain\Shared\Services\DocumentVoider;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Void kas masuk/keluar/transfer posted (PRD 8, D-087): jurnal dibalik bertanggal sama.
 * Pengembalian uang muka yang di-void mengembalikan sisa uang muka dokumen sumbernya (D-088).
 */
final class VoidCashTransactionAction
{
    public function __construct(private readonly DocumentVoider $voider) {}

    public function execute(User $actor, CashTransaction $transaction, ?string $reason): CashTransaction
    {
        $reason = $this->voider->reason($reason);

        return DB::transaction(function () use ($actor, $transaction, $reason): CashTransaction {
            $transaction = $this->voider->lockPosted($transaction);
            $this->voider->authorize($actor, $transaction->branchIds());
            $this->voider->ensureOpenPeriod($transaction->date);

            if ($transaction->isRefund()) {
                $this->restoreDeposit($transaction);
            }

            $this->voider->reverseJournals($transaction, $reason, $actor);
            $this->voider->markVoid($transaction, $reason, $actor);

            return $transaction->refresh();
        });
    }

    private function restoreDeposit(CashTransaction $refund): void
    {
        /** @var class-string<Model> $class */
        $class = $refund->source_type;
        $source = $class::query()->lockForUpdate()->findOrFail($refund->source_id);

        $source->forceFill(['deposit_remaining' => $source->getAttribute('deposit_remaining')->plus($refund->amount)])->save();
    }
}
