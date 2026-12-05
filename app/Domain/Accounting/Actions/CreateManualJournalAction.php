<?php

declare(strict_types=1);

namespace App\Domain\Accounting\Actions;

use App\Domain\Accounting\Actions\Concerns\BuildsManualJournal;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Accounting\Services\JournalService;
use App\Models\User;

/**
 * Jurnal umum manual (PRD 7.5): disimpan sebagai draft, diposting terpisah.
 */
final class CreateManualJournalAction
{
    use BuildsManualJournal;

    public function __construct(private readonly JournalService $journals) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(User $actor, array $data): Journal
    {
        return $this->journals->createDraft($this->buildEntry($actor, $data));
    }
}
