<?php

declare(strict_types=1);

namespace App\Domain\Period\Services;

use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Period\Enums\PeriodStatus;
use App\Domain\Period\Models\FiscalYear;
use App\Domain\Period\Models\Period;
use App\Domain\Tenancy\Models\CompanySetting;
use App\Domain\Tenancy\Services\CurrentCompany;
use App\Domain\Tenancy\Services\SubscriptionStatusService;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Tahun buku & periode bulanan (PRD 11.1). Semua tanggal berupa tanggal kalender (tanpa jam).
 */
final class PeriodService
{
    public const START_MONTH_SETTING = 'accounting.fiscal_year_start_month';

    public function __construct(
        private readonly CurrentCompany $currentCompany,
        private readonly SubscriptionStatusService $subscriptions,
    ) {}

    public function today(): CarbonImmutable
    {
        return $this->subscriptions->today($this->currentCompany->getOrFail());
    }

    /**
     * Bulan awal tahun buku perusahaan aktif (1 = Januari, bawaan PRD 11.1).
     */
    public function startMonth(): int
    {
        $value = CompanySetting::query()->where('key', self::START_MONTH_SETTING)->value('value');
        $month = is_numeric($value) ? (int) $value : 1;

        return $month >= 1 && $month <= 12 ? $month : 1;
    }

    /**
     * Tanggal mulai tahun buku yang memuat tanggal tertentu.
     */
    public function fiscalYearStartFor(DateTimeInterface $date, ?int $startMonth = null): CarbonImmutable
    {
        $date = CarbonImmutable::instance($date)->startOfDay();
        $startMonth ??= $this->startMonth();
        $start = CarbonImmutable::create($date->year, $startMonth, 1)->startOfDay();

        return $date->lessThan($start) ? $start->subYear() : $start;
    }

    public function periodFor(DateTimeInterface $date): ?Period
    {
        $day = CarbonImmutable::instance($date)->toDateString();

        return Period::query()
            ->where('starts_on', '<=', $day)
            ->where('ends_on', '>=', $day)
            ->first();
    }

    /**
     * Periode terbuka untuk tanggal transaksi; ditolak bila belum dibuat atau sudah ditutup (PRD 2.6).
     */
    public function openPeriodFor(DateTimeInterface $date): Period
    {
        // Kunci bersama: tutup bulan (FOR UPDATE) menunggu posting yang sedang berjalan di periode itu, dan sebaliknya.
        $day = CarbonImmutable::instance($date)->toDateString();
        $period = Period::query()
            ->where('starts_on', '<=', $day)
            ->where('ends_on', '>=', $day)
            ->sharedLock()
            ->first();

        if ($period === null) {
            throw AccountingException::make('period_missing', ['date' => CarbonImmutable::instance($date)->format('d/m/Y')]);
        }

        $period->loadMissing('fiscalYear');

        if (! $period->isOpen() || $period->fiscalYear->status !== PeriodStatus::Open) {
            throw AccountingException::make('period_closed', ['period' => $period->label()]);
        }

        return $period;
    }

    /**
     * Membuat tahun buku beserta 12 periode bulanannya. Pemanggil bertanggung jawab atas transaksi & penguncian.
     */
    public function createFiscalYear(CarbonImmutable $startsOn): FiscalYear
    {
        $startsOn = $startsOn->startOfMonth()->startOfDay();
        $endsOn = $startsOn->addYear()->subDay();

        if (FiscalYear::query()->where('starts_on', '<=', $endsOn->toDateString())->where('ends_on', '>=', $startsOn->toDateString())->exists()) {
            throw AccountingException::make('fiscal_year_overlap');
        }

        $fiscalYear = FiscalYear::query()->create([
            'name' => $startsOn->month === 1 ? (string) $startsOn->year : $startsOn->year.'/'.$endsOn->year,
            'starts_on' => $startsOn,
            'ends_on' => $endsOn,
        ]);

        for ($number = 1; $number <= 12; $number++) {
            $periodStart = $startsOn->addMonthsNoOverflow($number - 1);

            Period::query()->create([
                'fiscal_year_id' => $fiscalYear->id,
                'number' => $number,
                'starts_on' => $periodStart,
                'ends_on' => $periodStart->endOfMonth()->startOfDay(),
            ]);
        }

        return $fiscalYear;
    }
}
