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
use Illuminate\Support\Facades\DB;

/**
 * Tutup bulan (PRD 11.2, D-097): checklist tanpa butir 🔒 yang gagal, snapshot `period_balances`,
 * status `closed`, catat siapa & kapan. Periode ditutup berurutan.
 */
final class ClosePeriodAction
{
    public function __construct(
        private readonly PeriodChecklistService $checklist,
        private readonly PeriodBalanceSnapshot $snapshot,
        private readonly CurrentCompany $currentCompany,
    ) {}

    public function execute(User $actor, Period $period): Period
    {
        if (! $actor->can(Permission::PeriodCloseMonth->value)) {
            throw PeriodException::make('forbidden');
        }

        if ($this->currentCompany->isReadOnly()) {
            throw PeriodException::make('read_only');
        }

        return DB::transaction(function () use ($actor, $period): Period {
            // Semua operasi tutup/buka buku perusahaan dijalankan berurutan.
            FiscalYear::query()->lockForUpdate()->get();

            /** @var Period $locked */
            $locked = Period::query()->with('fiscalYear')->lockForUpdate()->findOrFail($period->getKey());

            if ($locked->isClosed()) {
                throw PeriodException::make('already_closed', ['period' => $locked->label()]);
            }

            $result = $this->checklist->check($locked);

            if (! $result->canClose()) {
                throw PeriodException::make('checklist_failed', [
                    'period' => $locked->label(),
                    'items' => implode('; ', array_map(fn ($item): string => $item->message, $result->blockers())),
                ]);
            }

            $this->snapshot->take($locked);

            $locked->forceFill([
                'status' => PeriodStatus::Closed,
                'closed_at' => now(),
                'closed_by' => $actor->getKey(),
            ])->save();

            return $locked;
        });
    }
}
