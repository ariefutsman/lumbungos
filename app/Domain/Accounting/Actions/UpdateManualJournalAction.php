<?php

declare(strict_types=1);

namespace App\Domain\Accounting\Actions;

use App\Domain\Accounting\Actions\Concerns\BuildsManualJournal;
use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Accounting\Services\JournalService;
use App\Domain\Tenancy\Services\BranchAccess;
use App\Models\User;

final class UpdateManualJournalAction
{
    use BuildsManualJournal;

    public function __construct(private readonly JournalService $journals) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(User $actor, Journal $journal, array $data): Journal
    {
        if (! $journal->isEditable() || ! app(BranchAccess::class)->canAccessBranch($actor, $journal->branch_id)) {
            throw AccountingException::make('not_editable');
        }

        return $this->journals->updateDraft($journal, $this->buildEntry($actor, $data));
    }
}
