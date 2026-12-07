<?php

declare(strict_types=1);

use App\Domain\Accounting\Actions\VoidJournalAction;
use App\Domain\Accounting\DTOs\JournalEntry;
use App\Domain\Accounting\DTOs\JournalLineData;
use App\Domain\Accounting\Enums\CashFlowCategory;
use App\Domain\Accounting\Enums\JournalOrigin;
use App\Domain\Accounting\Services\JournalService;
use App\Domain\Accounting\Services\LedgerService;
use App\Domain\Period\Actions\CloseFiscalYearAction;
use App\Domain\Period\Services\PeriodService;
use App\Domain\Reporting\DTOs\StatementGroup;
use App\Domain\Reporting\Services\AccountBalanceService;
use App\Domain\Reporting\Services\FinancialStatementService;
use App\Domain\Tenancy\Models\Branch;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;

/*
 * PRD 12.1 & AC Fase 11: Neraca seimbang dengan data kompleks, total Laba Rugi = Laba Tahun Berjalan di Neraca,
 * snapshot = perhitungan langsung, arus kas = perubahan saldo kas, perubahan ekuitas rekonsiliasi.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-10 10:00', 'Asia/Jakarta'));
    $this->company = $this->createCompany();
    $this->extendSubscription($this->company);
    $this->inCompany($this->company);
    $this->owner = $this->ownerOf($this->company);
    $this->actingAs($this->owner);
    $this->bandung = Branch::query()->create(['code' => 'BDG', 'name' => 'Bandung']);

    // Tahun 2026: modal, pinjaman bank, aset tetap, penjualan tunai dengan HPP, beban, prive, dua cabang, satu jurnal di-void.
    $this->seed2026 = function (): void {
        $this->postJournal('2026-01-02', [['1-1201', '50000000', '0'], ['3-1000', '0', '50000000']]);
        $this->postJournal('2026-01-05', [['1-1201', '20000000', '0'], ['2-2100', '0', '20000000']]);
        $this->postJournal('2026-01-10', [['1-2100', '12000000', '0'], ['1-1201', '0', '12000000']]);
        $this->postJournal('2026-01-15', [['1-1400', '8000000', '0'], ['2-1100', '0', '8000000']]);
        // Penjualan tunai + PPN, HPP dan persediaan di jurnal yang sama.
        $this->postJournal('2026-02-03', [
            ['1-1101', '11100000', '0'], ['4-1000', '0', '10000000'], ['2-1200', '0', '1100000'],
            ['5-1000', '6000000', '0'], ['1-1400', '0', '6000000'],
        ]);
        $this->postJournal('2026-02-20', [['2-1100', '8000000', '0'], ['1-1201', '0', '8000000']]);
        $this->postJournal('2026-03-01', [['6-1000', '2500000', '0'], ['1-1101', '0', '2500000']]);
        $this->postJournal('2026-03-31', [['6-5000', '250000', '0'], ['1-2900', '0', '250000']]);
        $this->postJournal('2026-04-02', [['1-1101', '3000000', '0'], ['4-2000', '0', '3000000']], $this->bandung->id);
        $this->postJournal('2026-04-05', [['6-2000', '1200000', '0'], ['1-1101', '0', '1200000']], $this->bandung->id);
        $this->postJournal('2026-04-10', [['3-2000', '700000', '0'], ['1-1101', '0', '700000']]);
        $this->postJournal('2026-05-01', [['7-2000', '150000', '0'], ['2-2100', '850000', '0'], ['1-1201', '0', '1000000']]);
        $wrong = $this->postJournal('2026-05-05', [['6-9000', '999000', '0'], ['1-1101', '0', '999000']]);
        app(VoidJournalAction::class)->execute($this->owner, $wrong, 'Salah input');
        // Kas dipindah dari Pusat ke Bandung (jurnal antar cabang).
        app(JournalService::class)->record(new JournalEntry(
            date: CarbonImmutable::parse('2026-05-10'),
            branchId: $this->branchId(),
            description: 'Pindah kas antar cabang',
            origin: JournalOrigin::Manual,
            lines: [
                new JournalLineData($this->accountId('1-1102'), Money::of('500000'), Money::zero(), branchId: $this->bandung->id),
                new JournalLineData($this->accountId('1-1101'), Money::zero(), Money::of('500000')),
            ],
        ));
    };
});

function statements(): FinancialStatementService
{
    return app(FinancialStatementService::class);
}

function groupTotal(array $groups): string
{
    return Money::sum(array_map(fn (StatementGroup $group) => $group->total, $groups))->toDecimalString();
}

it('laba rugi menghitung laba kotor, laba usaha, dan laba bersih', function () {
    ($this->seed2026)();

    $income = statements()->incomeStatement(CarbonImmutable::parse('2026-01-01'), CarbonImmutable::parse('2026-06-30'));

    // Pendapatan 13.000.000 − HPP 6.000.000 = 7.000.000; beban 2.500.000 + 250.000 + 1.200.000 = 3.950.000; bunga 150.000.
    expect($income->revenue->total->toDecimalString())->toBe('13000000.00')
        ->and($income->grossProfit()->toDecimalString())->toBe('7000000.00')
        ->and($income->operatingProfit()->toDecimalString())->toBe('3050000.00')
        ->and($income->netIncome()->toDecimalString())->toBe('2900000.00');

    $bandung = statements()->incomeStatement(CarbonImmutable::parse('2026-01-01'), CarbonImmutable::parse('2026-06-30'), [$this->bandung->id]);
    expect($bandung->netIncome()->toDecimalString())->toBe('1800000.00');
});

it('neraca seimbang dan laba tahun berjalan = total laba rugi sejak awal tahun (AC Fase 11)', function (string $date) {
    ($this->seed2026)();
    $asOf = CarbonImmutable::parse($date);

    foreach ([null, [$this->branchId()], [$this->bandung->id]] as $branches) {
        $sheet = statements()->balanceSheet($asOf, $branches);
        $income = statements()->incomeStatement(CarbonImmutable::parse('2026-01-01'), $asOf, $branches);

        expect($sheet->isBalanced())->toBeTrue()
            ->and($sheet->currentYearEarnings->toDecimalString())->toBe($income->netIncome()->toDecimalString())
            ->and($sheet->priorUnclosedEarnings->isZero())->toBeTrue()
            ->and($sheet->interBranch->isZero())->toBe($branches === null || $date < '2026-05-10');
    }
})->with(['2026-01-31', '2026-02-03', '2026-04-30', '2026-06-30']);

it('neraca konsisten sebelum & sesudah tutup tahun, dan laba tahun lalu yang belum ditutup tampil terpisah', function () {
    ($this->seed2026)();
    $this->travelTo(CarbonImmutable::parse('2027-02-10 10:00', 'Asia/Jakarta'));
    app(PeriodService::class)->createFiscalYear(CarbonImmutable::parse('2027-01-01'));
    $this->postJournal('2027-01-20', [['1-1101', '1000000', '0'], ['4-1000', '0', '1000000']]);

    // Tahun 2026 belum ditutup: laba 2026 = baris "laba tahun lalu belum ditutup".
    $open = statements()->balanceSheet(CarbonImmutable::parse('2027-01-31'));
    expect($open->isBalanced())->toBeTrue()
        ->and($open->currentYearEarnings->toDecimalString())->toBe('1000000.00')
        ->and($open->priorUnclosedEarnings->toDecimalString())->toBe('2900000.00');

    $before = statements()->balanceSheet(CarbonImmutable::parse('2026-12-31'));

    $this->closePeriodsThrough('2026-12-31');
    app(CloseFiscalYearAction::class)->execute($this->owner, $this->fiscalYearOf('2026-06-30'));

    // Per 31/12/2026: jurnal penutup tidak menghapus laba tahun berjalan.
    $after = statements()->balanceSheet(CarbonImmutable::parse('2026-12-31'));
    expect($after->isBalanced())->toBeTrue()
        ->and($after->currentYearEarnings->toDecimalString())->toBe('2900000.00')
        ->and($after->totalEquity()->toDecimalString())->toBe($before->totalEquity()->toDecimalString())
        ->and($after->totalAssets()->toDecimalString())->toBe($before->totalAssets()->toDecimalString());

    // Tahun baru: laba 2026 sudah masuk Laba Ditahan.
    $closed = statements()->balanceSheet(CarbonImmutable::parse('2027-01-31'));
    $retained = collect($closed->equity->lines)->first(fn ($line) => $line->account->code === '3-3000');
    expect($closed->isBalanced())->toBeTrue()
        ->and($closed->priorUnclosedEarnings->isZero())->toBeTrue()
        ->and($closed->currentYearEarnings->toDecimalString())->toBe('1000000.00')
        ->and($retained->amount->toDecimalString())->toBe('2900000.00');

    // Laba rugi 2026 tetap utuh walau sudah ditutup (jurnal penutup dikecualikan).
    expect(statements()->incomeStatement(CarbonImmutable::parse('2026-01-01'), CarbonImmutable::parse('2026-12-31'))->netIncome()->toDecimalString())
        ->toBe('2900000.00');
});

it('saldo dari snapshot periode tertutup sama dengan perhitungan langsung', function () {
    ($this->seed2026)();
    $this->closePeriodsThrough('2026-04-30');
    $this->postJournal('2026-05-25', [['1-1101', '450000', '0'], ['4-1000', '0', '450000']], $this->bandung->id);

    $balances = app(AccountBalanceService::class);

    foreach (['2026-03-31', '2026-04-30', '2026-05-15', '2026-06-30'] as $date) {
        foreach ([null, [$this->bandung->id]] as $branches) {
            $asOf = CarbonImmutable::parse($date);
            $snapshot = array_map(fn ($money) => $money->toDecimalString(), $balances->balancesAsOf($asOf, $branches));
            $direct = array_map(fn ($money) => $money->toDecimalString(), $balances->balancesAsOf($asOf, $branches, useSnapshot: false));
            ksort($snapshot);
            ksort($direct);

            expect($balances->snapshotPeriod($asOf))->not->toBeNull()
                ->and($snapshot)->toBe($direct);

            $trial = collect(app(LedgerService::class)->trialBalance($asOf, $branches)->rows)
                ->mapWithKeys(fn ($row) => [$row->account->id => $row->balance->toDecimalString()])->sortKeys()->all();
            expect($snapshot)->toBe($trial);
        }
    }
});

it('arus kas metode langsung: kelompok sesuai akun lawan dan rekonsiliasi dengan saldo kas', function () {
    ($this->seed2026)();

    $flow = statements()->cashFlow(CarbonImmutable::parse('2026-01-01'), CarbonImmutable::parse('2026-06-30'));

    expect($flow->reconciles())->toBeTrue()
        ->and($flow->opening->isZero())->toBeTrue()
        // Investasi: pembelian peralatan.
        ->and($flow->category(CashFlowCategory::Investing)->total->toDecimalString())->toBe('-12000000.00')
        // Pendanaan: modal 50 jt + pinjaman 20 jt − angsuran pokok 850 rb − prive 700 rb.
        ->and($flow->category(CashFlowCategory::Financing)->total->toDecimalString())->toBe('68450000.00')
        ->and($flow->interBranch->isZero())->toBeTrue();

    // HPP ↔ persediaan pada penjualan tunai tidak muncul; persediaan hanya dari pelunasan utang usaha.
    $operating = collect($flow->category(CashFlowCategory::Operating)->lines)->mapWithKeys(fn ($line) => [$line->account->code => $line->amount->toDecimalString()]);
    expect($operating->has('5-1000'))->toBeFalse()
        ->and($operating->has('1-1400'))->toBeFalse()
        ->and($operating['4-1000'])->toBe('10000000.00')
        ->and($operating['2-1200'])->toBe('1100000.00')
        ->and($operating['2-1100'])->toBe('-8000000.00');

    // Per cabang: transfer antar cabang tampil sebagai mutasi antar cabang, tetap rekonsiliasi.
    $bandung = statements()->cashFlow(CarbonImmutable::parse('2026-01-01'), CarbonImmutable::parse('2026-06-30'), [$this->bandung->id]);
    expect($bandung->reconciles())->toBeTrue()
        ->and($bandung->interBranch->toDecimalString())->toBe('500000.00')
        ->and($bandung->closing->toDecimalString())->toBe('2300000.00');
});

it('perubahan ekuitas: awal + mutasi modal/prive + laba bersih = akhir', function () {
    ($this->seed2026)();

    $equity = statements()->equityChanges(CarbonImmutable::parse('2026-02-01'), CarbonImmutable::parse('2026-06-30'));

    expect($equity->reconciles())->toBeTrue()
        ->and($equity->opening->toDecimalString())->toBe('50000000.00')
        ->and($equity->movements->total->toDecimalString())->toBe('-700000.00')
        ->and($equity->closing->toDecimalString())->toBe(statements()->balanceSheet(CarbonImmutable::parse('2026-06-30'))->totalEquity()->toDecimalString());
});
