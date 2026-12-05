<?php

declare(strict_types=1);

namespace App\Domain\Period\Actions;

use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Period\Models\FiscalYear;
use App\Domain\Period\Services\PeriodService;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Services\CurrentCompany;
use Illuminate\Support\Facades\DB;

/**
 * Membuat tahun buku berikutnya (setelah yang terakhir) atau sebelumnya (sebelum yang pertama), DECISIONS D-029.
 * Bila belum ada tahun buku sama sekali, dibuat tahun buku yang memuat hari ini.
 */
final class CreateFiscalYearAction
{
    public const NEXT = 'next';

    public const PREVIOUS = 'previous';

    public function __construct(
        private readonly PeriodService $periods,
        private readonly CurrentCompany $currentCompany,
    ) {}

    public function execute(string $direction = self::NEXT): FiscalYear
    {
        if (! in_array($direction, [self::NEXT, self::PREVIOUS], true)) {
            throw AccountingException::make('fiscal_year_direction');
        }

        return DB::transaction(function () use ($direction): FiscalYear {
            // Kunci baris perusahaan agar dua permintaan bersamaan tidak membuat tahun yang sama.
            Company::query()->whereKey($this->currentCompany->getOrFail()->getKey())->lockForUpdate()->first();

            $anchor = $direction === self::NEXT
                ? FiscalYear::query()->orderByDesc('starts_on')->first()
                : FiscalYear::query()->orderBy('starts_on')->first();

            if ($anchor === null) {
                return $this->periods->createFiscalYear($this->periods->fiscalYearStartFor($this->periods->today()));
            }

            $startsOn = $direction === self::NEXT
                ? $anchor->ends_on->addDay()
                : $anchor->starts_on->subYear();

            return $this->periods->createFiscalYear($startsOn);
        });
    }
}
