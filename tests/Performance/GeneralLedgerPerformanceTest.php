<?php

declare(strict_types=1);

use App\Filament\Pages\Reports\GeneralLedger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/*
 * AC Fase 12: Buku Besar dengan 100.000 baris jurnal tampil < 3 detik (dengan paginasi).
 *
 * Grup `performance` tidak ikut `php artisan test` biasa (phpunit.xml); jalankan dengan
 * `php artisan test --group=performance`. Data dibuat langsung dengan SQL agar cepat, tetap lewat trigger database:
 * baris ditambahkan ke jurnal draft, lalu semua jurnal diposting sekaligus (cek seimbang tetap berjalan).
 */

const LEDGER_ROWS = 100_000;
const LEDGER_LIMIT_SECONDS = 3.0;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-07 10:00', 'Asia/Jakarta'));
    $this->company = $this->createCompany();
    $this->extendSubscription($this->company);
    $this->inCompany($this->company);
    $this->actingAs($this->ownerOf($this->company));

    $companyId = $this->company->id;
    $branchId = $this->branchId();
    $cash = $this->accountId('1-1101');
    $sales = $this->accountId('4-1000');
    $expense = $this->accountId('6-9000');
    $rows = LEDGER_ROWS;

    // 100.000 jurnal sepanjang 1 Jan – 30 Nov 2026; setiap jurnal menyentuh Kas Besar (debit atau kredit).
    DB::statement(<<<SQL
        INSERT INTO journals (company_id, branch_id, date, description, origin, status, total_amount, created_at, updated_at)
        SELECT {$companyId}, {$branchId}, DATE '2026-01-01' + ((g - 1) % 334), 'Transaksi uji performa ' || g, 'manual', 'draft',
               (1000 + (g % 97) * 1000)::numeric(20,2), now(), now()
        FROM generate_series(1, {$rows}) AS g
    SQL);

    DB::statement(<<<SQL
        INSERT INTO journal_lines (company_id, journal_id, account_id, branch_id, date, line_no, debit, credit, created_at, updated_at)
        SELECT j.company_id, j.id, {$cash}, j.branch_id, j.date, 1,
               CASE WHEN j.id % 3 = 0 THEN 0 ELSE j.total_amount END,
               CASE WHEN j.id % 3 = 0 THEN j.total_amount ELSE 0 END, now(), now()
        FROM journals j WHERE j.company_id = {$companyId} AND j.status = 'draft'
        UNION ALL
        SELECT j.company_id, j.id, CASE WHEN j.id % 3 = 0 THEN {$expense} ELSE {$sales} END, j.branch_id, j.date, 2,
               CASE WHEN j.id % 3 = 0 THEN j.total_amount ELSE 0 END,
               CASE WHEN j.id % 3 = 0 THEN 0 ELSE j.total_amount END, now(), now()
        FROM journals j WHERE j.company_id = {$companyId} AND j.status = 'draft'
    SQL);

    DB::statement(<<<SQL
        UPDATE journals j
        SET status = 'posted', number = 'PERF/' || lpad(j.id::text, 7, '0'), posted_at = now(), period_id = p.id
        FROM periods p
        WHERE j.company_id = {$companyId} AND j.status = 'draft' AND p.company_id = j.company_id
          AND j.date BETWEEN p.starts_on AND p.ends_on
    SQL);

    DB::statement('ANALYZE journals');
    DB::statement('ANALYZE journal_lines');
});

it('Buku Besar 100.000 baris tampil di bawah 3 detik, halaman pertama maupun terakhir', function () {
    expect(DB::table('journal_lines')->where('account_id', $this->accountId('1-1101'))->count())->toBe(LEDGER_ROWS);

    $timings = [];

    // Halaman penuh lewat HTTP (layout, filter, tabel 50 baris, total, saldo awal & akhir).
    $start = hrtime(true);
    $this->get(GeneralLedger::getUrl(['account' => $this->accountId('1-1101'), 'until' => '2026-11-30'], tenant: $this->company))
        ->assertOk()
        ->assertSee('1-1101 · Kas Besar');
    $timings['http_first_page'] = (hrtime(true) - $start) / 1e9;

    // Seluruh tahun lewat filter form, lalu loncat ke halaman terakhir (OFFSET terbesar).
    $component = Livewire::test(GeneralLedger::class);

    $start = hrtime(true);
    $component->fillForm(['account_id' => $this->accountId('1-1101'), 'from' => '2026-01-01', 'until' => '2026-11-30'])
        ->assertSee('PERF/');
    $timings['full_year_first_page'] = (hrtime(true) - $start) / 1e9;

    $start = hrtime(true);
    $component->call('gotoPage', (int) ceil(LEDGER_ROWS / 50))
        ->assertSee('30/11/2026');
    $timings['full_year_last_page'] = (hrtime(true) - $start) / 1e9;

    fwrite(STDOUT, PHP_EOL.'Buku Besar '.number_format(LEDGER_ROWS, 0, ',', '.').' baris: '.collect($timings)
        ->map(fn (float $seconds, string $name): string => sprintf('%s %.2f dtk', $name, $seconds))
        ->implode(', ').PHP_EOL);

    foreach ($timings as $seconds) {
        expect($seconds)->toBeLessThan(LEDGER_LIMIT_SECONDS);
    }
})->group('performance');
