<?php

declare(strict_types=1);

namespace App\Domain\Accounting\Actions;

use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Accounting\Services\JournalService;
use App\Domain\Tenancy\Services\BranchAccess;
use App\Models\User;

final class PostJournalAction
{
    public function __construct(private readonly JournalService $journals) {}

    public function execute(User $actor, Journal $journal): Journal
    {
        if (! app(BranchAccess::class)->canAccessBranch($actor, $journal->branch_id)) {
            throw AccountingException::make('invalid_branch');
        }

        return $this->journals->post($journal, $actor);
    }
}
