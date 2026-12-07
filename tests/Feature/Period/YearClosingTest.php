<?php

declare(strict_types=1);

use App\Domain\Accounting\Actions\VoidJournalAction;
use App\Domain\Accounting\Enums\JournalOrigin;
use App\Domain\Accounting\Enums\JournalStatus;
use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Accounting\Services\JournalService;
use App\Domain\Accounting\Services\LedgerService;
use App\Domain\Period\Actions\CloseFiscalYearAction;
use App\Domain\Period\Actions\ReopenFiscalYearAction;
use App\Domain\Period\Actions\ReopenPeriodAction;
use App\Domain\Period\Actions\UpdateClosingSettingsAction;
use App\Domain\Period\Enums\PeriodStatus;
use App\Domain\Period\Exceptions\PeriodException;
use App\Domain\Period\Models\FiscalYear;
use App\Domain\Period\Models\PeriodBalance;
use App\Domain\Period\Services\PeriodService;
use App\Domain\Period\Services\YearClosingService;
use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Models\Branch;
use Carbon\CarbonImmutable;

/*
 * PRD 11.3 & AC Fase 10: setelah tutup tahun, saldo pendapatan & beban tahun baru = 0, Laba Ditahan bertambah sebesar
 * laba bersih, neraca tetap seimbang (skenario 15.8).
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-10 10:00', 'Asia/Jakarta'));
    $this->company = $this->createCompany();
    $this->extendSubscription($this->company);
    $this->inCompany($this->company);
    $this->owner = $this->ownerOf($this->company);
    $this->actingAs($this->owner);
    $this->bandung = Branch::query()->create(['code' => 'BDG', 'name' => 'Bandung']);

    // Pusat: laba 3.000.000; Bandung: rugi 200.000. Laba bersih 2.800.000.
    $this->postJournal('2026-01-02', [['1-1101', '10000000', '0'], ['3-1000', '0', '10000000']]);
    $this->postJournal('2026-03-10', [['1-1101', '5000000', '0'], ['4-1000', '0', '5000000']]);
    $this->postJournal('2026-04-10', [['5-1000', '1500000', '0'], ['1-1101', '0', '1500000']]);
    $this->postJournal('2026-05-10', [['6-1000', '600000', '0'], ['1-1101', '0', '600000']]);
    $this->postJournal('2026-05-20', [['1-1101', '100000', '0'], ['7-1000', '0', '100000']]);
    $this->postJournal('2026-06-01', [['1-1101', '300000', '0'], ['4-2000', '0', '300000']], $this->bandung->id);
    $this->postJournal('2026-06-02', [['6-2000', '500000', '0'], ['1-1101', '0', '500000']], $this->bandung->id);
    $this->postJournal('2026-06-05', [['3-2000', '400000', '0'], ['1-1101', '0', '400000']]);

    $this->travelTo(CarbonImmutable::parse('2027-01-05 10:00', 'Asia/Jakarta'));
    $this->year = $this->fiscalYearOf('2026-06-30');
});

/**
 * Saldo (debit − kredit) per akun dari neraca saldo pada tanggal tertentu.
 *
 * @return array<string, string>
 */
function balancesAt(string $date): array
{
    return collect(app(LedgerService::class)->trialBalance(CarbonImmutable::parse($date))->rows)
        ->mapWithKeys(fn ($row) => [$row->account->code => $row->balance->toDecimalString()])
        ->all();
}

it('menolak tutup tahun bila masih ada periode terbuka', function () {
    $this->closePeriodsThrough('2026-11-30');

    expect(fn () => app(CloseFiscalYearAction::class)->execute($this->owner, $this->year))
        ->toThrow(PeriodException::class, 'Masih ada 1 periode bulanan yang belum ditutup');
});

it('tutup tahun: pendapatan & beban nol, Laba Ditahan = laba bersih, neraca seimbang (AC Fase 10)', function () {
    $this->closePeriodsThrough('2026-12-31');

    $preview = app(YearClosingService::class)->preview($this->year);
    expect($preview->canClose())->toBeTrue()
        ->and($preview->netIncome->toDecimalString())->toBe('2800000.00')
        ->and($preview->totalDebit()->isEqualTo($preview->totalCredit()))->toBeTrue();

    $closed = app(CloseFiscalYearAction::class)->execute($this->owner, $this->year);

    expect($closed->status)->toBe(PeriodStatus::Closed)
        ->and($closed->closed_by)->toBe($this->owner->id);

    $journal = Journal::query()->findOrFail($closed->closing_journal_id);
    expect($journal->origin)->toBe(JournalOrigin::Closing)
        ->and($journal->status)->toBe(JournalStatus::Posted)
        ->and($journal->date->toDateString())->toBe('2026-12-31')
        ->and($journal->period_id)->toBe($this->periodOf('2026-12-31')->id);

    $balances = balancesAt('2027-01-31');
    $nominal = collect(app(LedgerService::class)->trialBalance(CarbonImmutable::parse('2027-01-31'))->rows)
        ->filter(fn ($row) => in_array($row->account->type, YearClosingService::NOMINAL_TYPES, true));

    expect($nominal)->toHaveCount(0)
        ->and($balances['3-3000'])->toBe('-2800000.00')
        ->and($balances['3-2000'])->toBe('400000.00') // Prive tidak ditutup (pengaturan bawaan nonaktif).
        ->and(app(LedgerService::class)->trialBalance(CarbonImmutable::parse('2027-01-31'))->isBalanced())->toBeTrue();

    // Laba Ditahan per cabang: Pusat +3.000.000, Bandung −200.000.
    $retained = Journal::query()->findOrFail($closed->closing_journal_id)->lines()->where('account_id', $this->accountId('3-3000'))->get();
    expect($retained->firstWhere('branch_id', $this->branchId())->credit->toDecimalString())->toBe('3000000.00')
        ->and($retained->firstWhere('branch_id', $this->bandung->id)->debit->toDecimalString())->toBe('200000.00');

    // Snapshot Desember diperbarui dengan jurnal penutup.
    $december = PeriodBalance::query()->where('period_id', $this->periodOf('2026-12-31')->id)->where('account_id', $this->accountId('4-1000'))->first();
    expect($december->closing_balance->isZero())->toBeTrue();

    // Tahun buku berikutnya dan 12 periodenya dibuat.
    $next = $this->fiscalYearOf('2027-01-01');
    expect($next->periods()->count())->toBe(12)
        ->and($next->status)->toBe(PeriodStatus::Open);

    // Laba rugi tahun baru dimulai dari nol.
    $this->postJournal('2027-01-03', [['1-1101', '250000', '0'], ['4-1000', '0', '250000']]);
    expect(balancesAt('2027-01-31')['4-1000'])->toBe('-250000.00');
});

it('opsi Prive ke Modal menutup saldo Prive ke Modal Pemilik', function () {
    app(UpdateClosingSettingsAction::class)->execute($this->owner, true);
    $this->closePeriodsThrough('2026-12-31');

    $preview = app(YearClosingService::class)->preview($this->year);
    expect($preview->drawing->toDecimalString())->toBe('400000.00');

    app(CloseFiscalYearAction::class)->execute($this->owner, $this->year);
    $balances = balancesAt('2027-01-31');

    expect($balances)->not->toHaveKey('3-2000')
        ->and($balances['3-1000'])->toBe('-9600000.00')
        ->and($balances['3-3000'])->toBe('-2800000.00');
});

it('tahun tertutup mengunci transaksi, void jurnal penutup ditolak, dan periodenya tidak bisa dibuka langsung', function () {
    $this->closePeriodsThrough('2026-12-31');
    $closed = app(CloseFiscalYearAction::class)->execute($this->owner, $this->year);

    expect(fn () => $this->postJournal('2026-12-20', [['1-1101', '1000', '0'], ['3-1000', '0', '1000']]))
        ->toThrow(AccountingException::class, 'sudah ditutup');

    expect(fn () => app(VoidJournalAction::class)->execute($this->owner, $closed->closingJournal, 'Salah'))
        ->toThrow(AccountingException::class, 'Jurnal penutup tidak bisa di-void');

    expect(fn () => app(ReopenPeriodAction::class)->execute($this->owner, $this->periodOf('2026-12-31'), 'Koreksi'))
        ->toThrow(PeriodException::class, 'sudah tutup tahun');

    expect(fn () => app(CloseFiscalYearAction::class)->execute($this->owner, $closed))
        ->toThrow(PeriodException::class, 'sudah ditutup');
});

it('buka kembali tahun membalik jurnal penutup dan membuka periode terakhir', function () {
    $this->closePeriodsThrough('2026-12-31');
    $closed = app(CloseFiscalYearAction::class)->execute($this->owner, $this->year);
    $closingJournal = $closed->closingJournal;

    $reopened = app(ReopenFiscalYearAction::class)->execute($this->owner, $closed, 'Ada biaya Desember tertinggal');

    expect($reopened->status)->toBe(PeriodStatus::Open)
        ->and($reopened->closing_journal_id)->toBeNull()
        ->and($reopened->reopen_reason)->toBe('Ada biaya Desember tertinggal')
        ->and($closingJournal->fresh()->status)->toBe(JournalStatus::Void)
        ->and($this->periodOf('2026-12-31')->status)->toBe(PeriodStatus::Open)
        ->and($this->periodOf('2026-11-30')->status)->toBe(PeriodStatus::Closed);

    expect(balancesAt('2026-12-31')['4-1000'])->toBe('-5000000.00')
        ->and(balancesAt('2026-12-31'))->not->toHaveKey('3-3000');

    // Koreksi lalu tutup lagi: laba bersih berubah.
    $this->postJournal('2026-12-28', [['6-3000', '300000', '0'], ['1-1101', '0', '300000']]);
    $this->closePeriod('2026-12-31');
    app(CloseFiscalYearAction::class)->execute($this->owner, $reopened);

    expect(balancesAt('2027-01-31')['3-3000'])->toBe('-2500000.00');
});

it('buka kembali tahun ditolak bila tahun berikutnya sudah punya periode tertutup', function () {
    $this->closePeriodsThrough('2026-12-31');
    $closed = app(CloseFiscalYearAction::class)->execute($this->owner, $this->year);

    $this->travelTo(CarbonImmutable::parse('2027-02-05 10:00', 'Asia/Jakarta'));
    $this->closePeriod('2027-01-31');

    expect(fn () => app(ReopenFiscalYearAction::class)->execute($this->owner, $closed, 'Koreksi'))
        ->toThrow(PeriodException::class, 'Periode Januari 2027 di tahun buku berikutnya sudah ditutup');
});

it('tutup tahun & buka kembali tahun hanya untuk Owner', function () {
    $this->closePeriodsThrough('2026-12-31');
    $accountant = $this->addMember($this->company, CompanyRole::Accountant);

    expect(fn () => app(CloseFiscalYearAction::class)->execute($accountant, $this->year))->toThrow(PeriodException::class, 'tidak punya hak')
        ->and(fn () => app(UpdateClosingSettingsAction::class)->execute($accountant, true))->toThrow(PeriodException::class, 'tidak punya hak');

    $closed = app(CloseFiscalYearAction::class)->execute($this->owner, $this->year);

    expect(fn () => app(ReopenFiscalYearAction::class)->execute($accountant, $closed, 'Koreksi'))->toThrow(PeriodException::class, 'tidak punya hak');
});

it('tahun sebelumnya harus ditutup lebih dulu', function () {
    $this->closePeriodsThrough('2026-12-31');
    $this->travelTo(CarbonImmutable::parse('2028-01-05 10:00', 'Asia/Jakarta'));
    app(PeriodService::class)->createFiscalYear(CarbonImmutable::parse('2027-01-01'));
    $this->closePeriodsThrough('2027-12-31');

    expect(fn () => app(CloseFiscalYearAction::class)->execute($this->owner, $this->fiscalYearOf('2027-06-30')))
        ->toThrow(PeriodException::class, 'Tahun buku 2026 belum ditutup');
});

it('tahun tanpa saldo laba rugi ditutup tanpa jurnal penutup', function () {
    $other = $this->createCompany();
    $this->extendSubscription($other);
    $this->inCompany($other);
    $this->actingAs($owner = $this->ownerOf($other));
    $year = FiscalYear::query()->orderBy('starts_on')->firstOrFail();
    $this->travelTo($year->ends_on->addDays(5)->setTime(10, 0));
    $this->closePeriodsThrough($year->ends_on->toDateString());

    $closed = app(CloseFiscalYearAction::class)->execute($owner, $year);

    expect($closed->isClosed())->toBeTrue()
        ->and($closed->closing_journal_id)->toBeNull()
        ->and(Journal::query()->where('origin', JournalOrigin::Closing->value)->count())->toBe(0);
});

it('jurnal penutup tidak bisa diposting lewat posting biasa', function () {
    expect(fn () => app(JournalService::class)->recordClosing(
        $this->journalEntry('2026-12-31', [['4-1000', '1000', '0'], ['3-3000', '0', '1000']]),
        $this->periodOf('2026-12-31'),
    ))->toThrow(AccountingException::class, 'Hanya jurnal penutup');

    expect(fn () => app(JournalService::class)->recordClosing(
        $this->journalEntry('2026-12-30', [['4-1000', '1000', '0'], ['3-3000', '0', '1000']], origin: JournalOrigin::Closing),
        $this->periodOf('2026-12-31'),
    ))->toThrow(AccountingException::class, 'Hanya jurnal penutup');
});
