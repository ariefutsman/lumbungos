<?php

declare(strict_types=1);

namespace App\Domain\Period\Actions;

use App\Domain\Period\Enums\PeriodStatus;
use App\Domain\Period\Exceptions\PeriodException;
use App\Domain\Period\Models\FiscalYear;
use App\Domain\Period\Models\Period;
use App\Domain\Period\Services\PeriodBalanceSnapshot;
use App\Domain\Period\Services\PeriodChecklistService;
use App\Domain\Tenancy\Enums\Permission;
use App\Domain\Tenancy\Services\CurrentCompany;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Buka kembali periode (PRD 11.2, D-097): hanya Owner, alasan wajib, tercatat di audit log.
 * Periode sesudahnya yang masih tertutup ikut dibuka (berurutan) dan snapshot-nya dihapus.
 * Periode di tahun buku yang sudah tutup tahun hanya bisa dibuka setelah tahunnya dibuka kembali.
 */
final class ReopenPeriodAction
{
    public function __construct(
        private readonly PeriodChecklistService $checklist,
        private readonly PeriodBalanceSnapshot $snapshot,
        private readonly CurrentCompany $currentCompany,
    ) {}

    /**
     * @return Collection<int, Period> semua periode yang dibuka, urut naik
     */
    public function execute(User $actor, Period $period, string $reason): Collection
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

        return DB::transaction(function () use ($actor, $period, $reason): Collection {
            FiscalYear::query()->lockForUpdate()->get();

            /** @var Period $locked */
            $locked = Period::query()->with('fiscalYear')->lockForUpdate()->findOrFail($period->getKey());

            if (! $locked->isClosed()) {
                throw PeriodException::make('not_closed', ['period' => $locked->label()]);
            }

            $periods = collect([$locked])->merge($this->checklist->closedAfter($locked));

            foreach ($periods as $item) {
                if ($item->fiscalYear->isClosed()) {
                    throw PeriodException::make('year_closed', ['period' => $item->label(), 'year' => $item->fiscalYear->name]);
                }
            }

            // Dibuka dari periode terakhir ke periode yang dipilih.
            foreach ($periods->reverse() as $item) {
                $this->reopen($item, $actor, $reason);
            }

            return $periods->values();
        });
    }

    /**
     * Dipakai juga oleh buka kembali tahun buku (periode terakhir tahun itu).
     */
    public function reopen(Period $period, User $actor, string $reason): void
    {
        $this->snapshot->forget($period);

        $period->forceFill([
            'status' => PeriodStatus::Open,
            'closed_at' => null,
            'closed_by' => null,
            'reopened_at' => now(),
            'reopened_by' => $actor->getKey(),
            'reopen_reason' => $reason,
        ])->save();
    }
}
