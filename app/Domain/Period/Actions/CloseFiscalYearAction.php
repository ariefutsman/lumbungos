<?php

declare(strict_types=1);

namespace App\Domain\Period\Actions;

use App\Domain\Accounting\DTOs\JournalEntry;
use App\Domain\Accounting\Enums\JournalOrigin;
use App\Domain\Accounting\Services\JournalService;
use App\Domain\Period\Enums\PeriodStatus;
use App\Domain\Period\Exceptions\PeriodException;
use App\Domain\Period\Models\FiscalYear;
use App\Domain\Period\Models\Period;
use App\Domain\Period\Services\PeriodBalanceSnapshot;
use App\Domain\Period\Services\PeriodService;
use App\Domain\Period\Services\YearClosingService;
use App\Domain\Tenancy\Enums\Permission;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Services\CurrentCompany;
use App\Models\User;
use App\Support\Formatting\Rupiah;
use Illuminate\Support\Facades\DB;

/**
 * Tutup tahun (PRD 11.3, D-098): 12 periode sudah ditutup → jurnal penutup ke Laba Ditahan (dan Prive ke Modal bila
 * diaktifkan) diposting ke periode terakhir, snapshot periode terakhir diperbarui, tahun buku dikunci, lalu tahun buku
 * berikutnya beserta 12 periodenya dibuat bila belum ada.
 */
final class CloseFiscalYearAction
{
    public function __construct(
        private readonly YearClosingService $closing,
        private readonly JournalService $journals,
        private readonly PeriodBalanceSnapshot $snapshot,
        private readonly PeriodService $periods,
        private readonly CurrentCompany $currentCompany,
    ) {}

    public function execute(User $actor, FiscalYear $fiscalYear): FiscalYear
    {
        if (! $actor->can(Permission::PeriodCloseYear->value)) {
            throw PeriodException::make('forbidden');
        }

        if ($this->currentCompany->isReadOnly()) {
            throw PeriodException::make('read_only');
        }

        return DB::transaction(function () use ($actor, $fiscalYear): FiscalYear {
            FiscalYear::query()->lockForUpdate()->get();

            /** @var FiscalYear $locked */
            $locked = FiscalYear::query()->findOrFail($fiscalYear->getKey());
            $preview = $this->closing->preview($locked);

            if (! $preview->canClose()) {
                throw PeriodException::make('year_blocked', ['year' => $locked->name, 'items' => implode('; ', $preview->blockers)]);
            }

            /** @var Period $lastPeriod */
            $lastPeriod = $locked->periods()->reorder()->orderByDesc('number')->lockForUpdate()->firstOrFail();
            $journalId = null;

            if ($preview->lines !== []) {
                $branchId = Branch::query()->where('is_active', true)->orderBy('id')->value('id')
                    ?? throw PeriodException::make('no_branch');

                $journal = $this->journals->recordClosing(new JournalEntry(
                    date: $locked->ends_on,
                    branchId: (int) $branchId,
                    description: __('period.year.closing_description', [
                        'year' => $locked->name,
                        'amount' => Rupiah::display($preview->netIncome),
                    ]),
                    origin: JournalOrigin::Closing,
                    lines: $preview->lines,
                    reference: __('period.year.closing_reference', ['year' => $locked->name]),
                    source: $locked,
                ), $lastPeriod, $actor);

                $journalId = $journal->id;
                $this->snapshot->take($lastPeriod);
            }

            $locked->forceFill([
                'status' => PeriodStatus::Closed,
                'closed_at' => now(),
                'closed_by' => $actor->getKey(),
                'closing_journal_id' => $journalId,
            ])->save();

            $nextStart = $locked->ends_on->addDay();

            if (FiscalYear::query()->where('starts_on', '<=', $nextStart->toDateString())->where('ends_on', '>=', $nextStart->toDateString())->doesntExist()) {
                $this->periods->createFiscalYear($nextStart);
            }

            return $locked->refresh();
        });
    }
}
