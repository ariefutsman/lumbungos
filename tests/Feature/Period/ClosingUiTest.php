<?php

declare(strict_types=1);

use App\Domain\Accounting\Enums\JournalOrigin;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Accounting\Services\JournalService;
use App\Domain\Period\Enums\PeriodStatus;
use App\Domain\Period\Models\Period;
use App\Domain\Period\Services\ClosingSettings;
use App\Domain\Tax\DTOs\TaxSettings;
use App\Domain\Tax\Services\TaxSettingsService;
use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Services\CurrentCompany;
use App\Filament\Pages\Accounting\ClosingPage;
use App\Filament\Resources\FiscalYears\Pages\ViewFiscalYear;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

/*
 * Halaman Tutup Buku (PRD 11.2–11.3).
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-03-10 10:00', 'Asia/Jakarta'));
    $this->company = $this->createCompany();
    $this->extendSubscription($this->company);
    $this->owner = $this->ownerOf($this->company);
    $this->actingInCompany($this->owner, $this->company);
    $this->inCompany($this->company);
});

it('menampilkan checklist, menautkan draft, lalu menutup periode berikutnya', function () {
    $draft = app(JournalService::class)->createDraft($this->journalEntry('2026-01-10', [['1-1101', '1000', '0'], ['3-1000', '0', '1000']]));

    Livewire::test(ClosingPage::class)
        ->assertSee('Periode berikutnya: Januari 2026')
        ->assertSee('Belum bisa ditutup')
        ->assertSee('Jurnal · '.__('sales.draft_number', ['id' => $draft->id]))
        ->assertActionVisible('closePeriod')
        ->assertActionDisabled('closePeriod');

    app(JournalService::class)->deleteDraft($draft);

    Livewire::test(ClosingPage::class)
        ->assertSee('Siap ditutup')
        ->assertActionEnabled('closePeriod')
        ->callAction('closePeriod')
        ->assertNotified('Periode Januari 2026 ditutup.')
        ->assertSee('Periode berikutnya: Februari 2026');

    expect($this->periodOf('2026-01-31')->status)->toBe(PeriodStatus::Closed);
});

it('owner membuka kembali periode dengan alasan', function () {
    $this->closePeriodsThrough('2026-02-28');
    $january = $this->periodOf('2026-01-31');

    Livewire::test(ClosingPage::class)
        ->assertSee('Februari 2026')
        ->mountAction(TestAction::make('reopenPeriod')->arguments(['period' => $january->id]))
        ->fillForm(['reason' => ''])
        ->callMountedAction()
        ->assertHasFormErrors(['reason' => 'required'])
        ->fillForm(['reason' => 'Faktur tertinggal'])
        ->callMountedAction()
        ->assertNotified('2 periode dibuka kembali.');

    expect(Period::query()->where('status', 'closed')->count())->toBe(0);
});

it('tutup tahun dengan pratinjau, lalu buka kembali tahun', function () {
    $this->postJournal('2026-02-10', [['1-1101', '800000', '0'], ['4-1000', '0', '800000']]);
    $this->travelTo(CarbonImmutable::parse('2027-01-05 10:00', 'Asia/Jakarta'));
    $this->closePeriodsThrough('2026-12-31');
    $year = $this->fiscalYearOf('2026-06-30');

    Livewire::test(ClosingPage::class)
        ->assertSee('Rp 800.000')
        ->assertDontSee('Buka kembali tahun')
        ->callAction(TestAction::make('closeYear')->arguments(['year' => $year->id]))
        ->assertNotified('Tahun buku 2026 ditutup.');

    $year->refresh();
    expect($year->isClosed())->toBeTrue()
        ->and(Journal::query()->where('origin', JournalOrigin::Closing->value)->count())->toBe(1);

    Livewire::test(ClosingPage::class)
        ->assertSee($year->closingJournal->number)
        ->callAction(TestAction::make('reopenYear')->arguments(['year' => $year->id]), ['reason' => 'Koreksi biaya'])
        ->assertNotified('Tahun buku 2026 dibuka kembali.');

    expect($year->fresh()->isClosed())->toBeFalse();
});

it('membuat jurnal PPh Final UMKM dari halaman bila skemanya aktif', function () {
    Livewire::test(ClosingPage::class)->assertActionHidden('pph');

    app(TaxSettingsService::class)->save(new TaxSettings(pphFinalUmkmEnabled: true));
    $this->postJournal('2026-01-10', [['1-1101', '4000000', '0'], ['4-1000', '0', '4000000']]);

    Livewire::test(ClosingPage::class)
        ->assertSee('Jurnal PPh Final UMKM bulan ini belum dibuat.')
        ->callAction('pph')
        ->assertNotified('Jurnal PPh Final UMKM Januari 2026 dibuat sebagai draft.');

    expect(Journal::query()->where('origin', JournalOrigin::PphFinalUmkm->value)->sole()->total_amount->toDecimalString())->toBe('20000.00');
});

it('pengaturan Prive ke Modal disimpan dari halaman', function () {
    Livewire::test(ClosingPage::class)
        ->callAction('settings', ['close_drawing' => true])
        ->assertNotified('Pengaturan tutup tahun disimpan.');

    expect(app(ClosingSettings::class)->closeDrawingToCapital())->toBeTrue();
});

it('akuntan menutup bulan tetapi tidak bisa membuka kembali, tutup tahun, atau mengubah pengaturan', function () {
    $this->closePeriod('2026-01-31');
    $accountant = $this->addMember($this->company, CompanyRole::Accountant);
    $this->actingInCompany($accountant, $this->company);

    Livewire::test(ClosingPage::class)
        ->assertActionVisible('closePeriod')
        ->assertActionHidden('settings')
        ->assertActionHidden(TestAction::make('reopenPeriod')->arguments(['period' => $this->periodOf('2026-01-31')->id]));
});

it('hak akses halaman Tutup Buku sesuai peran', function (CompanyRole $role, int $status) {
    $member = $this->addMember($this->company, $role, [$this->branchId()]);
    app(CurrentCompany::class)->forget();

    $this->actingAs($member)->get("/app/{$this->company->slug}/tutup-buku")->assertStatus($status);
})->with([
    'akuntan' => [CompanyRole::Accountant, 200],
    'admin' => [CompanyRole::Admin, 403],
    'kasir' => [CompanyRole::Cashier, 403],
]);

it('halaman tutup buku dan tahun buku bisa dibuka owner', function () {
    $this->closePeriod('2026-01-31');
    $base = "/app/{$this->company->slug}";
    app(CurrentCompany::class)->forget();

    $this->actingAs($this->owner)->get("{$base}/tutup-buku")->assertOk()->assertSee('Tutup Buku');

    Livewire::test(ViewFiscalYear::class, ['record' => $this->fiscalYearOf('2026-01-31')->getRouteKey()])
        ->assertOk()
        ->assertActionVisible('closing');
});
