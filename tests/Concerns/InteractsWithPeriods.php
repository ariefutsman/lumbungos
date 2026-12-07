<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Domain\Period\Actions\ClosePeriodAction;
use App\Domain\Period\Enums\PeriodStatus;
use App\Domain\Period\Models\FiscalYear;
use App\Domain\Period\Models\Period;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\Subscription;
use Carbon\CarbonImmutable;

trait InteractsWithPeriods
{
    /**
     * Test tutup buku memajukan waktu bertahun-tahun; langganan diperpanjang agar perusahaan tidak menjadi baca-saja.
     */
    protected function extendSubscription(Company $company, string $until = '2030-12-31'): void
    {
        Subscription::query()->whereBelongsTo($company)->update(['ends_on' => $until]);
    }

    protected function periodOf(string $date): Period
    {
        return Period::query()->with('fiscalYear')
            ->where('starts_on', '<=', $date)
            ->where('ends_on', '>=', $date)
            ->firstOrFail();
    }

    protected function fiscalYearOf(string $date): FiscalYear
    {
        return FiscalYear::query()
            ->where('starts_on', '<=', $date)
            ->where('ends_on', '>=', $date)
            ->firstOrFail();
    }

    protected function closePeriod(string $date): Period
    {
        return app(ClosePeriodAction::class)->execute($this->actor(), $this->periodOf($date));
    }

    /**
     * Tutup semua periode terbuka sampai bulan yang memuat tanggal ini (berurutan).
     */
    protected function closePeriodsThrough(string $date): void
    {
        $end = CarbonImmutable::parse($date)->endOfMonth()->toDateString();

        Period::query()
            ->where('status', PeriodStatus::Open->value)
            ->where('ends_on', '<=', $end)
            ->orderBy('starts_on')
            ->get()
            ->each(fn (Period $period) => app(ClosePeriodAction::class)->execute($this->actor(), $period));
    }
}
