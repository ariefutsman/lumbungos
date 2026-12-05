<?php

declare(strict_types=1);

use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Period\Actions\ChangeFiscalYearStartMonthAction;
use App\Domain\Period\Actions\CreateFiscalYearAction;
use App\Domain\Period\Models\FiscalYear;
use App\Domain\Period\Models\Period;
use App\Domain\Period\Services\PeriodService;
use Carbon\CarbonImmutable;

/*
 * PRD 11.1: tahun buku & periode (D-029).
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Jakarta'));
    $this->company = $this->createCompany();
    $this->inCompany($this->company);
});

it('membuat tahun buku berikutnya sehingga posting Januari 2027 bisa dilakukan', function () {
    $year = app(CreateFiscalYearAction::class)->execute(CreateFiscalYearAction::NEXT);

    expect($year->name)->toBe('2027')
        ->and($year->starts_on->toDateString())->toBe('2027-01-01')
        ->and($year->periods()->count())->toBe(12);

    $journal = $this->postJournal('2027-01-02', [['1-1101', '1000', '0'], ['3-1000', '0', '1000']]);

    expect($journal->number)->toBe('JV/PST/2027/01/00001');
});

it('membuat tahun buku sebelumnya untuk saldo awal di masa lalu', function () {
    $year = app(CreateFiscalYearAction::class)->execute(CreateFiscalYearAction::PREVIOUS);

    expect($year->name)->toBe('2025')
        ->and(FiscalYear::query()->count())->toBe(2)
        ->and(Period::query()->count())->toBe(24);
});

it('menolak tahun buku yang tumpang tindih', function () {
    app(PeriodService::class)->createFiscalYear(CarbonImmutable::parse('2026-06-01'));
})->throws(AccountingException::class, 'tumpang tindih');

it('mengubah bulan awal tahun buku selama belum ada jurnal', function () {
    $year = app(ChangeFiscalYearStartMonthAction::class)->execute(7);

    expect($year->name)->toBe('2026/2027')
        ->and($year->starts_on->toDateString())->toBe('2026-07-01')
        ->and($year->ends_on->toDateString())->toBe('2027-06-30')
        ->and(FiscalYear::query()->count())->toBe(1)
        ->and(app(PeriodService::class)->startMonth())->toBe(7);

    $next = app(CreateFiscalYearAction::class)->execute(CreateFiscalYearAction::NEXT);

    expect($next->starts_on->toDateString())->toBe('2027-07-01');
});

it('mengunci bulan awal tahun buku setelah ada jurnal', function () {
    $this->postJournal('2026-12-02', [['1-1101', '1000', '0'], ['3-1000', '0', '1000']]);

    app(ChangeFiscalYearStartMonthAction::class)->execute(4);
})->throws(AccountingException::class, 'sudah ada jurnal');

it('menemukan periode untuk tanggal tertentu', function () {
    $service = app(PeriodService::class);

    expect($service->periodFor(CarbonImmutable::parse('2026-02-28'))->number)->toBe(2)
        ->and($service->periodFor(CarbonImmutable::parse('2027-01-01')))->toBeNull()
        ->and($service->fiscalYearStartFor(CarbonImmutable::parse('2026-03-10'), 4)->toDateString())->toBe('2025-04-01');
});
