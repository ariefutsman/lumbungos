<?php

declare(strict_types=1);

namespace App\Domain\Accounting\Actions\Concerns;

use App\Domain\Accounting\DTOs\JournalEntry;
use App\Domain\Accounting\DTOs\JournalLineData;
use App\Domain\Accounting\Enums\JournalOrigin;
use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Tenancy\Services\BranchAccess;
use App\Models\User;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * Mengubah input form jurnal umum menjadi JournalEntry dan memeriksa akses cabang user (PRD 5, D-031).
 */
trait BuildsManualJournal
{
    /**
     * @param  array<string, mixed>  $data  date, branch_id, description, reference, lines[account_id, debit, credit, memo]
     */
    protected function buildEntry(User $actor, array $data): JournalEntry
    {
        $branchId = (int) ($data['branch_id'] ?? 0);

        if (! app(BranchAccess::class)->canAccessBranch($actor, $branchId)) {
            throw AccountingException::make('invalid_branch');
        }

        try {
            $date = CarbonImmutable::parse((string) ($data['date'] ?? ''))->startOfDay();
        } catch (Throwable) {
            throw AccountingException::make('invalid_date');
        }

        $lines = array_map(
            fn (array $row): JournalLineData => JournalLineData::fromArray($row),
            array_values(array_filter((array) ($data['lines'] ?? []), 'is_array')),
        );

        return new JournalEntry(
            date: $date,
            branchId: $branchId,
            description: (string) ($data['description'] ?? ''),
            origin: JournalOrigin::Manual,
            lines: $lines,
            reference: isset($data['reference']) ? (string) $data['reference'] : null,
        );
    }
}
