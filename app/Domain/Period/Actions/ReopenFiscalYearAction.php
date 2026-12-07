<?php

declare(strict_types=1);

namespace App\Domain\Period\Actions;

use App\Domain\Accounting\Models\Journal;
use App\Domain\Accounting\Services\JournalService;
use App\Domain\Period\Enums\PeriodStatus;
use App\Domain\Period\Exceptions\PeriodException;
use App\Domain\Period\Models\FiscalYear;
use App\Domain\Period\Models\Period;
use App\Domain\Tenancy\Enums\Permission;
use App\Domain\Tenancy\Services\CurrentCompany;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Buka kembali tahun buku (D-098): hanya Owner, alasan wajib. Tahun buku & periode terakhirnya dibuka, lalu jurnal
 * penutup dibalik (jurnal pembalik bertanggal sama). Ditolak bila tahun berikutnya sudah punya periode tertutup.
 */
final class ReopenFiscalYearAction
{
    public function __construct(
        private readonly ReopenPeriodAction $reopenPeriod,
        private readonly JournalService $journals,
        private readonly CurrentCompany $currentCompany,
    ) {}

    public function execute(User $actor, FiscalYear $fiscalYear, string $reason): FiscalYear
    {
        if (! $actor->can(Permission::PeriodReopen->value)) {
            throw PeriodException::make('forbidden');
        }

        if ($this->currentCompany->isReadOnly()) {
            throw PeriodException::make('read_only');
        }

        $reason = trim($reason);

        if ($reason === '') {
            throw PeriodException::make('reason_required');
        }

        return DB::transaction(function () use ($actor, $fiscalYear, $reason): FiscalYear {
            FiscalYear::query()->lockForUpdate()->get();

            /** @var FiscalYear $locked */
            $locked = FiscalYear::query()->findOrFail($fiscalYear->getKey());

            if (! $locked->isClosed()) {
                throw PeriodException::make('year_not_closed', ['year' => $locked->name]);
            }

            $laterClosed = Period::query()
                ->where('starts_on', '>', $locked->ends_on->toDateString())
                ->where('status', PeriodStatus::Closed->value)
                ->orderBy('starts_on')
                ->first();

            if ($laterClosed !== null) {
                throw PeriodException::make('later_period_closed', ['period' => $laterClosed->label()]);
            }

            $journalId = $locked->closing_journal_id;

            $locked->forceFill([
                'status' => PeriodStatus::Open,
                'closed_at' => null,
                'closed_by' => null,
                'closing_journal_id' => null,
                'reopened_at' => now(),
                'reopened_by' => $actor->getKey(),
                'reopen_reason' => $reason,
            ])->save();

            /** @var Period $lastPeriod */
            $lastPeriod = $locked->periods()->reorder()->orderByDesc('number')->lockForUpdate()->firstOrFail();
            $this->reopenPeriod->reopen($lastPeriod, $actor, $reason);

            $journal = $journalId === null ? null : Journal::query()->find($journalId);

            if ($journal !== null && $journal->isPosted()) {
                $this->journals->reverse($journal, $reason, $actor);
            }

            return $locked->refresh();
        });
    }
}
