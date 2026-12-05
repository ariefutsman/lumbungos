<?php

declare(strict_types=1);

use App\Domain\Accounting\Services\JournalService;
use App\Domain\Period\Models\Period;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/*
 * PRD 2.4: keseimbangan jurnal divalidasi di service DAN di database. Test ini melewati service
 * (query mentah) untuk membuktikan lapisan database tetap menolak data yang salah.
 *
 * Trigger keseimbangan bersifat DEFERRABLE (diperiksa saat commit); RefreshDatabase tidak pernah commit,
 * jadi pemeriksaan dipicu dengan SET CONSTRAINTS ALL IMMEDIATE.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Jakarta'));
    $this->company = $this->createCompany();
    $this->inCompany($this->company);
});

function insertRawJournal(int $companyId, int $branchId, int $periodId, string $status, array $lines): int
{
    $id = DB::table('journals')->insertGetId([
        'company_id' => $companyId,
        'branch_id' => $branchId,
        'date' => '2026-12-05',
        'description' => 'Langsung ke database',
        'origin' => 'manual',
        'status' => 'draft',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    foreach ($lines as $index => [$accountId, $debit, $credit]) {
        DB::table('journal_lines')->insert([
            'company_id' => $companyId,
            'journal_id' => $id,
            'account_id' => $accountId,
            'branch_id' => $branchId,
            'date' => '2026-12-05',
            'line_no' => $index + 1,
            'debit' => $debit,
            'credit' => $credit,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    if ($status !== 'draft') {
        DB::table('journals')->where('id', $id)->update([
            'status' => $status,
            'number' => 'RAW-'.$id,
            'period_id' => $periodId,
            'posted_at' => now(),
        ]);
    }

    return $id;
}

function periodIdFor(string $date): int
{
    return (int) Period::query()->where('starts_on', '<=', $date)->where('ends_on', '>=', $date)->value('id');
}

it('menolak commit jurnal posted yang tidak seimbang', function () {
    insertRawJournal($this->company->id, $this->branchId(), periodIdFor('2026-12-05'), 'posted', [
        [$this->accountId('1-1101'), '1000', '0'],
        [$this->accountId('3-1000'), '0', '999'],
    ]);

    DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
})->throws(QueryException::class, 'tidak seimbang');

it('menolak commit jurnal posted dengan satu baris', function () {
    insertRawJournal($this->company->id, $this->branchId(), periodIdFor('2026-12-05'), 'posted', [
        [$this->accountId('1-1101'), '1000', '0'],
    ]);

    DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
})->throws(QueryException::class, 'tidak seimbang');

it('menerima jurnal posted yang seimbang', function () {
    insertRawJournal($this->company->id, $this->branchId(), periodIdFor('2026-12-05'), 'posted', [
        [$this->accountId('1-1101'), '1000', '0'],
        [$this->accountId('3-1000'), '0', '1000'],
    ]);

    DB::statement('SET CONSTRAINTS ALL IMMEDIATE');

    expect(DB::table('journals')->where('status', 'posted')->count())->toBe(1);
});

it('membiarkan draft yang belum seimbang', function () {
    insertRawJournal($this->company->id, $this->branchId(), periodIdFor('2026-12-05'), 'draft', [
        [$this->accountId('1-1101'), '1000', '0'],
    ]);

    DB::statement('SET CONSTRAINTS ALL IMMEDIATE');

    expect(DB::table('journals')->where('status', 'draft')->count())->toBe(1);
});

it('menolak baris jurnal dengan debit dan kredit sekaligus', function () {
    insertRawJournal($this->company->id, $this->branchId(), periodIdFor('2026-12-05'), 'draft', [
        [$this->accountId('1-1101'), '1000', '1000'],
    ]);
})->throws(QueryException::class, 'journal_lines_amount_check');

it('menolak baris jurnal bernilai negatif', function () {
    insertRawJournal($this->company->id, $this->branchId(), periodIdFor('2026-12-05'), 'draft', [
        [$this->accountId('1-1101'), '-5', '0'],
    ]);
})->throws(QueryException::class, 'journal_lines_amount_check');

it('menolak jurnal posted tanpa nomor atau periode', function () {
    $id = insertRawJournal($this->company->id, $this->branchId(), periodIdFor('2026-12-05'), 'draft', [
        [$this->accountId('1-1101'), '1000', '0'],
        [$this->accountId('3-1000'), '0', '1000'],
    ]);

    DB::table('journals')->where('id', $id)->update(['status' => 'posted']);
})->throws(QueryException::class, 'journals_posted_fields_check');

it('hanya mengizinkan posted menjadi void, tanpa mengubah isi jurnal', function () {
    $journal = $this->postJournal('2026-12-05', [['1-1101', '1000', '0'], ['3-1000', '0', '1000']]);

    DB::table('journals')->where('id', $journal->id)->update([
        'status' => 'void',
        'voided_at' => now(),
        'void_reason' => 'Uji',
        'total_amount' => '1',
    ]);
})->throws(QueryException::class, 'tidak boleh diubah');

it('menolak mengembalikan jurnal void ke posted', function () {
    $journal = $this->postJournal('2026-12-05', [['1-1101', '1000', '0'], ['3-1000', '0', '1000']]);
    app(JournalService::class)->reverse($journal, 'Uji');

    DB::table('journals')->where('id', $journal->id)->update(['status' => 'posted']);
})->throws(QueryException::class, 'tidak boleh diubah');

it('menolak nomor jurnal ganda dalam satu perusahaan', function () {
    $journal = $this->postJournal('2026-12-05', [['1-1101', '1000', '0'], ['3-1000', '0', '1000']]);

    insertRawJournal($this->company->id, $this->branchId(), periodIdFor('2026-12-05'), 'draft', []);
    DB::table('journals')->where('status', 'draft')->update([
        'status' => 'posted',
        'number' => $journal->number,
        'period_id' => periodIdFor('2026-12-05'),
        'posted_at' => now(),
    ]);
})->throws(QueryException::class, 'journals_company_id_number_unique');
