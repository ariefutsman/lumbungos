<?php

declare(strict_types=1);

use App\Domain\Accounting\Enums\JournalOrigin;
use App\Domain\Accounting\Enums\JournalStatus;
use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Accounting\Services\JournalService;
use App\Domain\Period\Actions\CreatePphFinalUmkmJournalAction;
use App\Domain\Period\Exceptions\PeriodException;
use App\Domain\Period\Services\PeriodChecklistService;
use App\Domain\Period\Services\PphFinalUmkmCalculator;
use App\Domain\Tax\Actions\UpdateTaxSettingsAction;
use App\Domain\Tax\DTOs\TaxSettings;
use App\Domain\Tax\Exceptions\TaxException;
use App\Domain\Tax\Services\TaxSettingsService;
use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Models\Branch;
use Carbon\CarbonImmutable;

/*
 * PRD 9.3 & Fase 10: jurnal otomatis PPh Final UMKM (draft) dari omzet bruto bulanan (D-099).
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-03-05 10:00', 'Asia/Jakarta'));
    $this->company = $this->createCompany();
    $this->extendSubscription($this->company);
    $this->inCompany($this->company);
    $this->owner = $this->ownerOf($this->company);
    $this->actingAs($this->owner);
    $this->bandung = Branch::query()->create(['code' => 'BDG', 'name' => 'Bandung']);

    app(TaxSettingsService::class)->save(new TaxSettings(pphFinalUmkmEnabled: true));

    $this->seedRevenue = function (): void {
        // Pusat 10.000.000 penjualan + 2.000.000 jasa; Bandung 3.000.333 penjualan.
        $this->postJournal('2026-02-03', [['1-1101', '10000000', '0'], ['4-1000', '0', '10000000']]);
        $this->postJournal('2026-02-04', [['1-1101', '2000000', '0'], ['4-2000', '0', '2000000']]);
        $this->postJournal('2026-02-05', [['1-1101', '3000333', '0'], ['4-1000', '0', '3000333']], $this->bandung->id);
        // Tidak dihitung: pendapatan lain-lain, retur (tidak mengurangi), bulan lain, jurnal yang di-void.
        $this->postJournal('2026-02-06', [['1-1101', '500000', '0'], ['4-9000', '0', '500000']]);
        $this->postJournal('2026-02-07', [['4-1100', '400000', '0'], ['1-1101', '0', '400000']]);
        $this->postJournal('2026-01-20', [['1-1101', '7000000', '0'], ['4-1000', '0', '7000000']]);
        $voided = $this->postJournal('2026-02-08', [['1-1101', '9000000', '0'], ['4-1000', '0', '9000000']]);
        app(JournalService::class)->reverse($voided, 'Salah input');
    };
});

it('akun dasar omzet bawaan adalah Penjualan dan Pendapatan Jasa', function () {
    expect(app(TaxSettingsService::class)->pphFinalUmkmRevenueAccountIds())
        ->toBe([$this->accountId('4-1000'), $this->accountId('4-2000')]);
});

it('menghitung omzet bruto dari kredit akun pendapatan pada jurnal posted bulan itu', function () {
    ($this->seedRevenue)();

    $result = app(PphFinalUmkmCalculator::class)->calculate($this->periodOf('2026-02-28'));

    // 15.000.333 × 0,5% = 75.001,665 → HALF_UP rupiah penuh = 75.002.
    expect($result->base->toDecimalString())->toBe('15000333.00')
        ->and($result->tax->toDecimalString())->toBe('75002.00')
        ->and($result->baseByBranch[$this->branchId()]->toDecimalString())->toBe('12000000.00')
        ->and($result->baseByBranch[$this->bandung->id]->toDecimalString())->toBe('3000333.00')
        ->and($result->taxByBranch[$this->branchId()]->plus($result->taxByBranch[$this->bandung->id])->toDecimalString())->toBe('75002.00');
});

it('membuat jurnal draft (D) Beban Pajak (K) Utang PPh Final UMKM per cabang, lalu menghitung ulang draftnya', function () {
    ($this->seedRevenue)();
    $period = $this->periodOf('2026-02-28');

    $journal = app(CreatePphFinalUmkmJournalAction::class)->execute($this->owner, $period);

    expect($journal->status)->toBe(JournalStatus::Draft)
        ->and($journal->origin)->toBe(JournalOrigin::PphFinalUmkm)
        ->and($journal->date->toDateString())->toBe('2026-02-28')
        ->and($journal->total_amount->toDecimalString())->toBe('75002.00');

    $lines = $journal->lines()->get();
    expect($lines->where('account_id', $this->accountId('6-7000'))->sum(fn ($line) => (float) $line->debit->toDecimalString()))->toEqual(75002.0)
        ->and($lines->where('account_id', $this->accountId('2-1600'))->pluck('branch_id')->sort()->values()->all())->toBe(collect([$this->branchId(), $this->bandung->id])->sort()->values()->all());

    // Draft memblokir tutup bulan.
    $checklist = app(PeriodChecklistService::class)->check($period);
    expect($checklist->item('drafts')->blocks())->toBeTrue()
        ->and($checklist->item('pph_final_umkm')->passed)->toBeTrue();

    // Omzet bertambah → draft yang sama dihitung ulang, tidak ganda.
    $this->postJournal('2026-02-20', [['1-1101', '1000000', '0'], ['4-1000', '0', '1000000']]);
    $again = app(CreatePphFinalUmkmJournalAction::class)->execute($this->owner, $period);

    expect($again->id)->toBe($journal->id)
        ->and($again->total_amount->toDecimalString())->toBe('80002.00')
        ->and(Journal::query()->where('origin', JournalOrigin::PphFinalUmkm->value)->count())->toBe(1);

    // Diposting akuntan → tidak bisa dihitung ulang, bulan bisa ditutup.
    app(JournalService::class)->post($again);
    expect(fn () => app(CreatePphFinalUmkmJournalAction::class)->execute($this->owner, $period))
        ->toThrow(PeriodException::class, 'sudah diposting');

    $this->closePeriodsThrough('2026-02-28');
    expect($this->periodOf('2026-02-28')->isClosed())->toBeTrue();
});

it('draft PPh Final UMKM bisa dihapus tetapi tidak diubah lewat form jurnal umum', function () {
    ($this->seedRevenue)();
    $journal = app(CreatePphFinalUmkmJournalAction::class)->execute($this->owner, $this->periodOf('2026-02-28'));

    expect($this->owner->can('update', $journal))->toBeFalse()
        ->and($this->owner->can('delete', $journal))->toBeTrue()
        ->and($this->owner->can('post', $journal))->toBeTrue();
});

it('ditolak bila skema nonaktif, tanpa omzet, periode tertutup, atau tanpa hak', function () {
    $period = $this->periodOf('2026-02-28');

    expect(fn () => app(CreatePphFinalUmkmJournalAction::class)->execute($this->owner, $period))
        ->toThrow(PeriodException::class, 'Tidak ada omzet bruto');

    $admin = $this->addMember($this->company, CompanyRole::Admin);
    expect(fn () => app(CreatePphFinalUmkmJournalAction::class)->execute($admin, $period))
        ->toThrow(PeriodException::class, 'tidak punya hak');

    $this->closePeriod('2026-01-31');
    expect(fn () => app(CreatePphFinalUmkmJournalAction::class)->execute($this->owner, $this->periodOf('2026-01-31')))
        ->toThrow(AccountingException::class, 'sudah ditutup');

    app(TaxSettingsService::class)->save(new TaxSettings(pphFinalUmkmEnabled: false));
    expect(fn () => app(CreatePphFinalUmkmJournalAction::class)->execute($this->owner, $period))
        ->toThrow(PeriodException::class, 'tidak aktif');
});

it('pengaturan pajak memvalidasi akun dasar omzet', function () {
    $base = ['is_pkp' => false, 'prices_include_vat' => false, 'pph_final_umkm_enabled' => true, 'rounding_mode' => 'half_up', 'rounding_precision' => 0];

    expect(fn () => app(UpdateTaxSettingsAction::class)->execute([...$base, 'pph_final_umkm_revenue_account_ids' => []]))
        ->toThrow(TaxException::class, 'Pilih minimal satu akun pendapatan');
    expect(fn () => app(UpdateTaxSettingsAction::class)->execute([...$base, 'pph_final_umkm_revenue_account_ids' => [$this->accountId('1-1101')]]))
        ->toThrow(TaxException::class, 'hanya boleh akun detail bertipe pendapatan');

    app(UpdateTaxSettingsAction::class)->execute([...$base, 'pph_final_umkm_revenue_account_ids' => [$this->accountId('4-2000')]]);
    ($this->seedRevenue)();

    expect(app(PphFinalUmkmCalculator::class)->calculate($this->periodOf('2026-02-28'))->base->toDecimalString())->toBe('2000000.00');
});
