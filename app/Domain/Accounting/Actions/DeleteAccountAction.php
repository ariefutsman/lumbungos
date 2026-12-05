<?php

declare(strict_types=1);

namespace App\Domain\Accounting\Actions;

use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Services\AccountMappingService;
use App\Domain\Accounting\Services\AccountUsageService;
use Illuminate\Support\Facades\DB;

/**
 * Akun boleh dihapus (soft delete) hanya bila bukan akun sistem, belum punya transaksi,
 * tidak punya anak, tidak dipakai sebagai akun default, dan tidak dirujuk master data (PRD 6.2).
 */
final class DeleteAccountAction
{
    public function __construct(
        private readonly AccountMappingService $mappings,
        private readonly AccountUsageService $usage,
    ) {}

    public function execute(Account $account): void
    {
        DB::transaction(function () use ($account): void {
            $account = Account::query()->lockForUpdate()->findOrFail($account->getKey());

            if ($reason = $this->blockingReason($account)) {
                throw AccountingException::make($reason);
            }

            $account->delete();
        });
    }

    /**
     * Kunci pesan galat bila akun tidak boleh dihapus, atau null bila boleh.
     */
    public function blockingReason(Account $account): ?string
    {
        return match (true) {
            $account->is_system => 'account_delete_system',
            $account->hasJournalLines() => 'account_delete_has_lines',
            $account->children()->exists() => 'account_delete_has_children',
            $this->mappings->isMapped($account) => 'account_mapped',
            $this->usage->isUsedByMasterData($account) => 'account_in_use',
            default => null,
        };
    }
}
