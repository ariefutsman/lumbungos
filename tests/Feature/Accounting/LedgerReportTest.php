<?php

declare(strict_types=1);

use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Services\JournalService;
use App\Domain\Accounting\Services\LedgerService;
use App\Domain\Tenancy\Models\Branch;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/*
 * AC Fase 2: neraca saldo selalu seimbang. Plus buku besar (saldo awal, saldo berjalan, saldo akhir) dan jurnal umum.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Jakarta'));
    $this->company = $this->createCompany();
    $this->inCompany($this->company);
    $this->ledger = app(LedgerService::class);
    $this->bandung = Branch::query()->create(['code' => 'BDG', 'name' => 'Bandung']);
});

it('selalu seimbang untuk jurnal acak di banyak akun dan cabang, termasuk void', function () {
    $accounts = Account::query()->postable()->where('code', '!=', '3-4000')->pluck('code')->all();
    $branches = [$this->branchId(), $this->bandung->id];
    mt_srand(20261206);

    $posted = [];

    for ($i = 0; $i < 40; $i++) {
        $lineCount = mt_rand(2, 5);
        $lines = [];
        $remaining = 0;

        // Debit acak (sen), lalu kredit dibagi ke sisa baris agar total sama persis.
        for ($n = 0; $n < $lineCount - 1; $n++) {
            $cents = mt_rand(1, 50_000_000);
            $remaining += $cents;
            $lines[] = [$accounts[array_rand($accounts)], number_format($cents / 100, 2, '.', ''), '0'];
        }

        $lines[] = [$accounts[array_rand($accounts)], '0', number_format($remaining / 100, 2, '.', '')];

        $posted[] = $this->postJournal('2026-12-'.str_pad((string) mt_rand(1, 14), 2, '0', STR_PAD_LEFT), $lines, $branches[$i % 2]);
    }

    foreach (array_slice($posted, 0, 5) as $journal) {
        app(JournalService::class)->reverse($journal, 'Uji void');
    }

    // Pemeriksaan keseimbangan di database ikut dijalankan.
    DB::statement('SET CONSTRAINTS ALL IMMEDIATE');

    foreach ([null, [$this->branchId()], [$this->bandung->id]] as $scope) {
        foreach (['2026-12-01', '2026-12-07', '2026-12-31'] as $date) {
            $report = $this->ledger->trialBalance(CarbonImmutable::parse($date), $scope);

            expect($report->isBalanced())->toBeTrue("Neraca saldo {$date} tidak seimbang")
                ->and($report->totalDebit->toDecimalString())->toBe($report->totalCredit->toDecimalString());
        }
    }

    $all = $this->ledger->trialBalance(CarbonImmutable::parse('2026-12-31'));
    $pusat = $this->ledger->trialBalance(CarbonImmutable::parse('2026-12-31'), [$this->branchId()]);
    $bandung = $this->ledger->trialBalance(CarbonImmutable::parse('2026-12-31'), [$this->bandung->id]);

    // Saldo gabungan per akun = jumlah saldo per cabang.
    $sum = [];
    foreach ([...$pusat->rows, ...$bandung->rows] as $row) {
        $sum[$row->account->code] = bcadd($sum[$row->account->code] ?? '0', $row->balance->toDecimalString(), 2);
    }
    foreach ($all->rows as $row) {
        expect($row->balance->toDecimalString())->toBe($sum[$row->account->code]);
    }
});

it('menampilkan saldo di sisi debit atau kredit sesuai tanda saldo', function () {
    $this->postJournal('2026-12-02', [['1-1101', '5000000', '0'], ['3-1000', '0', '5000000']]);
    $this->postJournal('2026-12-03', [['6-2000', '1500000', '0'], ['1-1101', '0', '1500000']]);

    $rows = collect($this->ledger->trialBalance(CarbonImmutable::parse('2026-12-31'))->rows)
        ->keyBy(fn ($row) => $row->account->code);

    expect($rows['1-1101']->debit()->toDecimalString())->toBe('3500000.00')
        ->and($rows['1-1101']->credit()->isZero())->toBeTrue()
        ->and($rows['3-1000']->credit()->toDecimalString())->toBe('5000000.00')
        ->and($rows['6-2000']->debit()->toDecimalString())->toBe('1500000.00')
        ->and($rows->keys()->all())->toBe(['1-1101', '3-1000', '6-2000']);
});

it('tidak menghitung draft dan menghitung per tanggal', function () {
    app(JournalService::class)->createDraft($this->journalEntry('2026-12-01', [['1-1101', '999', '0'], ['3-1000', '0', '999']]));
    $this->postJournal('2026-12-10', [['1-1101', '1000', '0'], ['3-1000', '0', '1000']]);

    expect($this->ledger->trialBalance(CarbonImmutable::parse('2026-12-09'))->rows)->toBe([])
        ->and($this->ledger->trialBalance(CarbonImmutable::parse('2026-12-10'))->totalDebit->toDecimalString())->toBe('1000.00');
});

it('menyertakan akun bersaldo nol bila diminta', function () {
    $report = $this->ledger->trialBalance(CarbonImmutable::parse('2026-12-31'), null, includeZero: true);

    expect(count($report->rows))->toBe(Account::query()->where('is_header', false)->count())
        ->and($report->isBalanced())->toBeTrue();
});

it('menghitung buku besar: saldo awal, saldo berjalan, dan saldo akhir', function () {
    $this->postJournal('2026-11-20', [['1-1101', '1000000', '0'], ['3-1000', '0', '1000000']]);
    $this->postJournal('2026-12-02', [['1-1101', '250000', '0'], ['4-1000', '0', '250000']]);
    $this->postJournal('2026-12-05', [['6-2000', '400000', '0'], ['1-1101', '0', '400000']]);
    $this->postJournal('2026-12-05', [['1-1101', '50000', '0'], ['4-1000', '0', '50000']], $this->bandung->id);

    $kas = Account::query()->where('code', '1-1101')->firstOrFail();
    $result = $this->ledger->ledger($kas, CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-31'));

    expect($result->opening->toDecimalString())->toBe('1000000.00')
        ->and($result->rows->total())->toBe(3)
        ->and($result->rows->getCollection()->map(fn ($row) => $row->balance->toDecimalString())->all())
        ->toBe(['1250000.00', '850000.00', '900000.00'])
        ->and($result->totalDebit->toDecimalString())->toBe('300000.00')
        ->and($result->totalCredit->toDecimalString())->toBe('400000.00')
        ->and($result->closing->toDecimalString())->toBe('900000.00');

    $pusat = $this->ledger->ledger($kas, CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-31'), [$this->branchId()]);

    expect($pusat->closing->toDecimalString())->toBe('850000.00');
});

it('menjaga saldo berjalan tetap benar di halaman berikutnya', function () {
    for ($day = 1; $day <= 6; $day++) {
        $this->postJournal('2026-12-0'.$day, [['1-1101', '100', '0'], ['3-1000', '0', '100']]);
    }

    $kas = Account::query()->where('code', '1-1101')->firstOrFail();
    $page2 = $this->ledger->ledger($kas, CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-31'), null, perPage: 4, page: 2);

    expect($page2->rows->getCollection()->map(fn ($row) => $row->balance->toDecimalString())->all())
        ->toBe(['500.00', '600.00'])
        ->and($page2->closing->toDecimalString())->toBe('600.00');
});

it('menampilkan jurnal umum beserta total periode', function () {
    $this->postJournal('2026-11-30', [['1-1101', '1', '0'], ['3-1000', '0', '1']]);
    $this->postJournal('2026-12-02', [['1-1101', '1000', '0'], ['3-1000', '0', '1000']]);
    $this->postJournal('2026-12-03', [['6-2000', '300', '0'], ['1-1101', '0', '300']], $this->bandung->id);

    $from = CarbonImmutable::parse('2026-12-01');
    $until = CarbonImmutable::parse('2026-12-31');

    expect($this->ledger->journals($from, $until)->total())->toBe(2)
        ->and($this->ledger->journals($from, $until, [$this->bandung->id])->total())->toBe(1)
        ->and($this->ledger->totals($from, $until)['debit']->toDecimalString())->toBe('1300.00')
        ->and($this->ledger->totals($from, $until)['credit']->toDecimalString())->toBe('1300.00');
});

it('tidak mencampur data perusahaan lain', function () {
    $this->postJournal('2026-12-02', [['1-1101', '1000', '0'], ['3-1000', '0', '1000']]);

    $this->inCompany($this->createCompany());

    expect($this->ledger->trialBalance(CarbonImmutable::parse('2026-12-31'))->rows)->toBe([])
        ->and($this->ledger->journals(CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-31'))->total())->toBe(0);
});
