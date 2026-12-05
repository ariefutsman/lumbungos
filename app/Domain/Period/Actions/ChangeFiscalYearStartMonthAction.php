<?php

declare(strict_types=1);

namespace App\Domain\Period\Actions;

use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Period\Models\FiscalYear;
use App\Domain\Period\Models\Period;
use App\Domain\Period\Services\PeriodService;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\CompanySetting;
use App\Domain\Tenancy\Services\CurrentCompany;
use Illuminate\Support\Facades\DB;

/**
 * Mengubah bulan awal tahun buku. Hanya boleh selama belum ada jurnal (termasuk draft); tahun buku dibuat ulang (D-029).
 */
final class ChangeFiscalYearStartMonthAction
{
    public function __construct(
        private readonly PeriodService $periods,
        private readonly CurrentCompany $currentCompany,
    ) {}

    public function execute(int $month): FiscalYear
    {
        if ($month < 1 || $month > 12) {
            throw AccountingException::make('fiscal_year_start_month');
        }

        return DB::transaction(function () use ($month): FiscalYear {
            Company::query()->whereKey($this->currentCompany->getOrFail()->getKey())->lockForUpdate()->first();

            if (Journal::query()->exists()) {
                throw AccountingException::make('fiscal_year_locked');
            }

            Period::query()->delete();
            FiscalYear::query()->delete();

            CompanySetting::query()->updateOrCreate(
                ['key' => PeriodService::START_MONTH_SETTING],
                ['value' => $month],
            );

            return $this->periods->createFiscalYear($this->periods->fiscalYearStartFor($this->periods->today(), $month));
        });
    }
}
