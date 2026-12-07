<?php

declare(strict_types=1);

namespace App\Domain\Accounting\Actions;

use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Accounting\Services\JournalService;
use App\Domain\Tenancy\Services\BranchAccess;
use App\Models\User;

/**
 * Draft jurnal manual boleh dihapus; jurnal posted hanya bisa di-void (D-027).
 */
final class DeleteDraftJournalAction
{
    public function __construct(private readonly JournalService $journals) {}

    public function execute(User $actor, Journal $journal): void
    {
        if (! $journal->isDeletable() || ! app(BranchAccess::class)->canAccessBranch($actor, $journal->branch_id)) {
            throw AccountingException::make('not_editable');
        }

        $this->journals->deleteDraft($journal);
    }
}
