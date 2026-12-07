<?php

declare(strict_types=1);

namespace App\Domain\Accounting\Actions;

use App\Domain\Accounting\Enums\JournalOrigin;
use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Accounting\Services\JournalService;
use App\Domain\Tenancy\Services\BranchAccess;
use App\Models\User;

/**
 * Void jurnal dari menu Jurnal Umum. Jurnal dari dokumen sumber di-void lewat dokumennya (Fase 8).
 */
final class VoidJournalAction
{
    public function __construct(private readonly JournalService $journals) {}

    public function execute(User $actor, Journal $journal, string $reason): Journal
    {
        if (! app(BranchAccess::class)->canAccessBranch($actor, $journal->branch_id)) {
            throw AccountingException::make('invalid_branch');
        }

        if ($journal->origin === JournalOrigin::Document) {
            throw AccountingException::make('void_document_journal');
        }

        if ($journal->origin === JournalOrigin::Closing) {
            throw AccountingException::make('void_closing_journal');
        }

        return $this->journals->reverse($journal, $reason, $actor);
    }
}
