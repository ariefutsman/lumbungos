<?php

declare(strict_types=1);

use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Services\JournalService;
use App\Domain\Accounting\Services\LedgerService;
use App\Domain\Audit\Models\Activity;
use App\Domain\Inventory\Models\InventoryRecalculation;
use App\Domain\Period\Actions\ClosePeriodAction;
use App\Domain\Period\Actions\ReopenPeriodAction;
use App\Domain\Period\Enums\PeriodStatus;
use App\Domain\Period\Exceptions\PeriodException;
use App\Domain\Period\Models\Period;
use App\Domain\Period\Models\PeriodBalance;
use App\Domain\Period\Services\PeriodChecklistService;
use App\Domain\Tax\DTOs\TaxSettings;
use App\Domain\Tax\Services\TaxSettingsService;
use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Models\Branch;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/*
 * PRD 11.2: checklist, snapshot period_balances, buka kembali (Owner), skenario 15.7.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-03-10 10:00', 'Asia/Jakarta'));
    $this->company = $this->createCompany();
    $this->extendSubscription($this->company);
    $this->inCompany($this->company);
    $this->owner = $this->ownerOf($this->company);
    $this->actingAs($this->owner);
});

it('menutup bulan: snapshot sama dengan neraca saldo per cabang dan pelaku tercatat', function () {
    $bandung = Branch::query()->create(['code' => 'BDG', 'name' => 'Bandung']);
    $this->postJournal('2026-01-05', [['1-1101', '5000000', '0'], ['3-1000', '0', '5000000']]);
    $this->postJournal('2026-01-20', [['1-1101', '750000', '0'], ['4-2000', '0', '750000']], $bandung->id);
    $this->postJournal('2026-02-03', [['6-2000', '100000', '0'], ['1-1101', '0', '100000']]);

    $period = $this->closePeriod('2026-01-31');

    expect($period->status)->toBe(PeriodStatus::Closed)
        ->and($period->closed_by)->toBe($this->owner->id)
        ->and($period->closed_at)->not->toBeNull();

    $rows = PeriodBalance::query()->where('period_id', $period->id)->get();
    $cashPusat = $rows->first(fn (PeriodBalance $row) => $row->branch_id === $this->branchId() && $row->account_id === $this->accountId('1-1101'));
    $revenueBandung = $rows->first(fn (PeriodBalance $row) => $row->branch_id === $bandung->id && $row->account_id === $this->accountId('4-2000'));

    expect($rows)->toHaveCount(4)
        ->and($cashPusat->debit->toDecimalString())->toBe('5000000.00')
        ->and($cashPusat->closing_balance->toDecimalString())->toBe('5000000.00')
        ->and($revenueBandung->credit->toDecimalString())->toBe('750000.00')
        ->and($revenueBandung->closing_balance->toDecimalString())->toBe('-750000.00');

    $trial = app(LedgerService::class)->trialBalance(CarbonImmutable::parse('2026-01-31'));
    $sum = Money::sum($rows->map(fn (PeriodBalance $row) => $row->closing_balance->abs())->all());
    expect($sum->isEqualTo($trial->totalDebit->plus($trial->totalCredit)))->toBeTrue();

    // Februari: saldo akhir kumulatif termasuk Januari.
    $this->travelTo(CarbonImmutable::parse('2026-03-10 10:00', 'Asia/Jakarta'));
    $february = $this->closePeriod('2026-02-28');
    $cash = PeriodBalance::query()->where('period_id', $february->id)->where('account_id', $this->accountId('1-1101'))->where('branch_id', $this->branchId())->first();
    expect($cash->debit->toDecimalString())->toBe('0.00')
        ->and($cash->credit->toDecimalString())->toBe('100000.00')
        ->and($cash->closing_balance->toDecimalString())->toBe('4900000.00');
});

it('transaksi baru bertanggal di bulan tertutup ditolak (skenario 15.7)', function () {
    $this->closePeriod('2026-01-31');

    expect(fn () => $this->postJournal('2026-01-15', [['1-1101', '1000', '0'], ['3-1000', '0', '1000']]))
        ->toThrow(AccountingException::class, 'Periode Januari 2026 sudah ditutup');

    expect(fn () => $this->invoice($this->customer(), [
        'date' => '2026-01-20',
        'lines' => [['product_id' => $this->serviceProduct()->id, 'quantity' => '1', 'unit_price' => '100000']],
    ]))->toThrow(AccountingException::class, 'sudah ditutup');

    // Februari masih terbuka.
    expect($this->postJournal('2026-02-02', [['1-1101', '1000', '0'], ['3-1000', '0', '1000']])->isPosted())->toBeTrue();
});

it('periode ditutup berurutan dan hanya setelah berakhir', function () {
    expect(fn () => $this->closePeriod('2026-02-28'))->toThrow(PeriodException::class, 'Tutup periode Januari 2026 terlebih dahulu');

    $this->closePeriod('2026-01-31');
    $this->closePeriod('2026-02-28');

    expect(fn () => $this->closePeriod('2026-03-31'))->toThrow(PeriodException::class, 'Periode baru bisa ditutup setelah 31/03/2026');
    expect(fn () => $this->closePeriod('2026-01-31'))->toThrow(PeriodException::class, 'sudah ditutup');
});

it('dokumen dan jurnal draft di periode itu memblokir tutup bulan', function () {
    $draft = app(JournalService::class)->createDraft($this->journalEntry('2026-01-10', [['1-1101', '1000', '0'], ['3-1000', '0', '1000']]));
    $invoice = $this->draftInvoice($this->customer(), [
        'date' => '2026-01-12',
        'lines' => [['product_id' => $this->serviceProduct()->id, 'quantity' => '1', 'unit_price' => '100000']],
    ]);
    // Draft di bulan lain tidak dihitung.
    app(JournalService::class)->createDraft($this->journalEntry('2026-02-10', [['1-1101', '1000', '0'], ['3-1000', '0', '1000']]));

    $checklist = app(PeriodChecklistService::class)->check($this->periodOf('2026-01-31'));
    $drafts = $checklist->item('drafts');

    expect($checklist->canClose())->toBeFalse()
        ->and($drafts->passed)->toBeFalse()
        ->and($drafts->message)->toBe('2 draft di periode ini. Posting, hapus, atau ubah tanggalnya.')
        ->and(collect($drafts->details)->pluck('model')->map(fn ($model) => $model::class)->all())->toBe([get_class($invoice), get_class($draft)]);

    expect(fn () => $this->closePeriod('2026-01-31'))->toThrow(PeriodException::class, '2 draft');

    app(JournalService::class)->deleteDraft($draft);
    $invoice->delete();

    expect($this->closePeriod('2026-01-31')->isClosed())->toBeTrue();
});

it('hitung ulang stok yang belum selesai memblokir, yang gagal hanya peringatan', function () {
    $product = $this->stockProduct();
    $recalculation = InventoryRecalculation::query()->create([
        'product_id' => $product->id,
        'warehouse_id' => $this->warehouseId(),
        'from_date' => '2026-01-15',
        'status' => 'pending',
    ]);

    expect(fn () => $this->closePeriod('2026-01-31'))->toThrow(PeriodException::class, 'hitung ulang biaya rata-rata masih menunggu');

    $recalculation->forceFill(['status' => 'failed'])->save();
    $checklist = app(PeriodChecklistService::class)->check($this->periodOf('2026-01-31'));

    expect($checklist->canClose())->toBeTrue()
        ->and(collect($checklist->warnings())->pluck('key')->all())->toBe(['recalculation_failed']);

    expect($this->closePeriod('2026-01-31')->isClosed())->toBeTrue();
});

it('peringatan PPh Final UMKM hanya muncul bila skemanya aktif dan tidak memblokir', function () {
    $checklist = app(PeriodChecklistService::class)->check($this->periodOf('2026-01-31'));
    expect($checklist->item('pph_final_umkm'))->toBeNull();

    app(TaxSettingsService::class)->save(new TaxSettings(pphFinalUmkmEnabled: true));
    $checklist = app(PeriodChecklistService::class)->check($this->periodOf('2026-01-31'));

    expect($checklist->item('pph_final_umkm')->warns())->toBeTrue()
        ->and($checklist->canClose())->toBeTrue();
});

it('jurnal tidak seimbang di database memblokir tutup bulan', function () {
    $journal = $this->postJournal('2026-01-05', [['1-1101', '1000', '0'], ['3-1000', '0', '1000']]);
    // Merusak data langsung di database (melewati trigger pengaman) untuk menguji cek integritas.
    DB::statement('ALTER TABLE journal_lines DISABLE TRIGGER USER');
    DB::table('journal_lines')->where('journal_id', $journal->id)->where('credit', '>', 0)->update(['credit' => '900']);
    DB::statement('ALTER TABLE journal_lines ENABLE TRIGGER USER');

    $item = app(PeriodChecklistService::class)->check($this->periodOf('2026-01-31'))->item('integrity');

    expect($item->blocks())->toBeTrue()
        ->and($item->message)->toBe('1 jurnal tidak seimbang.');
});

it('buka kembali hanya Owner dengan alasan, periode sesudahnya ikut dibuka, dan tercatat di audit log', function () {
    $this->postJournal('2026-01-05', [['1-1101', '1000', '0'], ['3-1000', '0', '1000']]);
    $this->closePeriodsThrough('2026-02-28');
    $january = $this->periodOf('2026-01-31');

    $accountant = $this->addMember($this->company, CompanyRole::Accountant);
    expect(fn () => app(ReopenPeriodAction::class)->execute($accountant, $january, 'Koreksi'))->toThrow(PeriodException::class, 'tidak punya hak');
    expect(fn () => app(ReopenPeriodAction::class)->execute($this->owner, $january, '  '))->toThrow(PeriodException::class, 'Alasan wajib diisi');

    $reopened = app(ReopenPeriodAction::class)->execute($this->owner, $january, 'Faktur tertinggal');

    expect($reopened->map(fn (Period $period) => $period->label())->all())->toBe(['Januari 2026', 'Februari 2026'])
        ->and(Period::query()->where('status', 'closed')->count())->toBe(0)
        ->and(PeriodBalance::query()->count())->toBe(0);

    $january->refresh();
    expect($january->reopen_reason)->toBe('Faktur tertinggal')
        ->and($january->reopened_by)->toBe($this->owner->id)
        ->and($january->closed_at)->toBeNull();

    $events = Activity::query()->where('subject_type', $january->getMorphClass())->where('subject_id', $january->id)->pluck('event')->all();
    expect($events)->toContain('closed')->toContain('reopened');

    $log = Activity::query()->where('subject_id', $january->id)->where('subject_type', $january->getMorphClass())->where('event', 'reopened')->first();
    expect($log->attribute_changes['attributes']['reopen_reason'])->toBe('Faktur tertinggal');

    // Bisa diposting lagi lalu ditutup kembali.
    expect($this->postJournal('2026-01-20', [['1-1101', '1000', '0'], ['3-1000', '0', '1000']])->isPosted())->toBeTrue();
    expect($this->closePeriod('2026-01-31')->isClosed())->toBeTrue();
});

it('akuntan boleh tutup bulan, admin dan kasir tidak', function (CompanyRole $role, bool $allowed) {
    $user = $this->addMember($this->company, $role, [$this->branchId()]);
    $action = fn () => app(ClosePeriodAction::class)->execute($user, $this->periodOf('2026-01-31'));

    if ($allowed) {
        expect($action()->isClosed())->toBeTrue();
    } else {
        expect($action)->toThrow(PeriodException::class, 'tidak punya hak');
    }
})->with([
    'akuntan' => [CompanyRole::Accountant, true],
    'admin' => [CompanyRole::Admin, false],
    'kasir' => [CompanyRole::Cashier, false],
]);

it('tutup bulan perusahaan lain tidak memengaruhi perusahaan ini', function () {
    $this->closePeriod('2026-01-31');

    $other = $this->createCompany();
    $this->extendSubscription($other);
    $this->inCompany($other);
    $this->actingAs($this->ownerOf($other));

    expect($this->periodOf('2026-01-31')->status)->toBe(PeriodStatus::Open)
        ->and(PeriodBalance::query()->count())->toBe(0)
        ->and($this->postJournal('2026-01-15', [['1-1101', '1000', '0'], ['3-1000', '0', '1000']])->isPosted())->toBeTrue();
});
