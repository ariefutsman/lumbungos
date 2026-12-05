<?php

declare(strict_types=1);

use App\Domain\Accounting\Enums\JournalStatus;
use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\AccountMapping;
use App\Domain\Accounting\Models\DocumentNumberFormat;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Period\Models\FiscalYear;
use App\Filament\Pages\Accounting\AccountMappings;
use App\Filament\Pages\Accounting\OpeningBalances;
use App\Filament\Pages\Reports\GeneralLedger;
use App\Filament\Resources\Accounts\Pages\CreateAccount;
use App\Filament\Resources\Accounts\Pages\EditAccount;
use App\Filament\Resources\DocumentNumberFormats\Pages\ListDocumentNumberFormats;
use App\Filament\Resources\FiscalYears\Pages\ListFiscalYears;
use App\Filament\Resources\Journals\Pages\CreateJournal;
use App\Filament\Resources\Journals\Pages\EditJournal;
use App\Filament\Resources\Journals\Pages\ViewJournal;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Repeater;
use Livewire\Livewire;

/*
 * Alur UI Filament untuk Fase 2: semua aksi lewat action/service domain.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Jakarta'));
    $this->company = $this->createCompany();
    $this->owner = $this->ownerOf($this->company);
    $this->actingInCompany($this->owner, $this->company);

    // Kunci item repeater menjadi 0, 1, ... agar data form bisa diisi dari test.
    $this->undoRepeaterFake = Repeater::fake();
});

afterEach(function () {
    ($this->undoRepeaterFake)();
});

function journalForm(array $lines, string $date = '2026-12-05'): array
{
    return [
        'date' => $date,
        'branch_id' => test()->branchId(),
        'description' => 'Bayar sewa toko',
        'reference' => 'KW-01',
        'lines' => collect($lines)->map(fn (array $line): array => [
            'account_id' => test()->accountId($line[0]),
            'memo' => null,
            'debit' => $line[1],
            'credit' => $line[2],
        ])->all(),
    ];
}

it('membuat draft jurnal dari form lalu memposting dan mem-void-nya', function () {
    Livewire::test(CreateJournal::class)
        ->fillForm(journalForm([['6-2000', '3000000', ''], ['1-1201', '', '3000000']]))
        ->call('create')
        ->assertHasNoFormErrors();

    $journal = Journal::query()->sole();

    expect($journal->status)->toBe(JournalStatus::Draft)
        ->and($journal->reference)->toBe('KW-01')
        ->and($journal->lines()->count())->toBe(2);

    Livewire::test(ViewJournal::class, ['record' => $journal->getRouteKey()])
        ->callAction('post')
        ->assertNotified();

    expect($journal->fresh()->status)->toBe(JournalStatus::Posted)
        ->and($journal->fresh()->number)->toBe('JV/PST/2026/12/00001');

    Livewire::test(ViewJournal::class, ['record' => $journal->getRouteKey()])
        ->callAction('void', ['reason' => 'Salah rekening'])
        ->assertNotified();

    expect($journal->fresh()->status)->toBe(JournalStatus::Void)
        ->and(Journal::query()->count())->toBe(2);
});

it('memberi tahu dan tetap draft bila jurnal tidak seimbang diposting', function () {
    Livewire::test(CreateJournal::class)
        ->fillForm(journalForm([['6-2000', '3000000', ''], ['1-1201', '', '2000000']]))
        ->call('create')
        ->assertHasNoFormErrors();

    $journal = Journal::query()->sole();

    Livewire::test(ViewJournal::class, ['record' => $journal->getRouteKey()])
        ->callAction('post')
        ->assertNotified('Jurnal tidak seimbang: total debit Rp 3.000.000,00, total kredit Rp 2.000.000,00.');

    expect($journal->fresh()->status)->toBe(JournalStatus::Draft);
});

it('mengubah draft jurnal lewat form', function () {
    Livewire::test(CreateJournal::class)
        ->fillForm(journalForm([['6-2000', '100', ''], ['1-1101', '', '100']]))
        ->call('create');

    $journal = Journal::query()->sole();

    Livewire::test(EditJournal::class, ['record' => $journal->getRouteKey()])
        ->assertFormSet(['description' => 'Bayar sewa toko'])
        ->fillForm(journalForm([['6-3000', '250', ''], ['1-1101', '', '250']], '2026-12-07'))
        ->call('save')
        ->assertHasNoFormErrors();

    $journal->refresh();

    expect($journal->date->toDateString())->toBe('2026-12-07')
        ->and($journal->total_amount->toDecimalString())->toBe('250.00')
        ->and($journal->lines()->first()->account_id)->toBe($this->accountId('6-3000'));
});

it('menolak nominal dengan format salah di form', function () {
    Livewire::test(CreateJournal::class)
        ->fillForm(journalForm([['6-2000', '1.000.000', ''], ['1-1101', '', '1000000']]))
        ->call('create')
        ->assertHasFormErrors();

    expect(Journal::query()->count())->toBe(0);
});

it('membuat akun baru lewat form', function () {
    Livewire::test(CreateAccount::class)
        ->fillForm([
            'parent_id' => Account::query()->where('code', '1-1200')->value('id'),
            'code' => '1-1202',
            'name' => 'Bank Mandiri',
            'type' => 'asset',
            'normal_balance' => 'debit',
            'is_cash_bank' => true,
            'is_active' => true,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Account::query()->where('code', '1-1202')->value('is_cash_bank'))->toBeTrue();
});

it('menyimpan akun default', function () {
    Livewire::test(AccountMappings::class)
        ->assertFormSet(['sales_revenue' => $this->accountId('4-1000')])
        ->fillForm(['sales_revenue' => $this->accountId('4-2000')])
        ->call('save')
        ->assertNotified('Akun default tersimpan.');

    expect(AccountMapping::query()->where('key', 'sales_revenue')->value('account_id'))->toBe($this->accountId('4-2000'));
});

it('menyimpan saldo awal lewat halaman Saldo Awal', function () {
    Livewire::test(OpeningBalances::class)
        ->fillForm([
            'branch_id' => $this->branchId(),
            'date' => '2026-11-30',
            'lines' => [
                ['account_id' => $this->accountId('1-1101'), 'debit' => '1500000', 'credit' => null],
                ['account_id' => $this->accountId('2-1800'), 'debit' => null, 'credit' => '500000'],
            ],
        ])
        ->call('save')
        ->assertNotified();

    $journal = Journal::query()->sole();

    expect($journal->lines()->count())->toBe(3)
        ->and($journal->total_amount->toDecimalString())->toBe('1500000.00');
});

it('membuat tahun buku berikutnya dari daftar tahun buku', function () {
    Livewire::test(ListFiscalYears::class)
        ->callAction('createNext')
        ->assertNotified('Tahun buku 2027 dibuat.');

    expect(FiscalYear::query()->count())->toBe(2);
});

it('menolak format penomoran yang tidak valid', function () {
    $format = DocumentNumberFormat::query()->where('doc_type', 'JV')->firstOrFail();

    Livewire::test(ListDocumentNumberFormats::class)
        ->callAction(TestAction::make('edit')->table($format), ['format' => 'JV/{TANGGAL}'])
        ->assertHasFormErrors(['format']);

    Livewire::test(ListDocumentNumberFormats::class)
        ->callAction(TestAction::make('edit')->table($format), ['format' => 'JU/{YYYY}/{SEQ:4}'])
        ->assertHasNoFormErrors();

    expect($format->fresh()->format)->toBe('JU/{YYYY}/{SEQ:4}');
});

it('menampilkan buku besar akun terpilih', function () {
    $this->postJournal('2026-12-02', [['1-1101', '750000', '0'], ['3-1000', '0', '750000']]);

    Livewire::test(GeneralLedger::class)
        ->fillForm(['account_id' => $this->accountId('1-1101'), 'from' => '2026-12-01', 'until' => '2026-12-31'])
        ->assertSee('1-1101 · Kas Besar')
        ->assertSee('JV/PST/2026/12/00001')
        ->assertSee('Rp 750.000');
});

it('mengubah akun lewat form tanpa membuka kunci akun sistem', function () {
    $account = Account::query()->where('code', '1-1300')->firstOrFail();

    Livewire::test(EditAccount::class, ['record' => $account->getRouteKey()])
        ->assertFormSet(['code' => '1-1300', 'type' => 'asset'])
        ->assertFormFieldIsDisabled('type')
        ->fillForm(['name' => 'Piutang Dagang'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($account->fresh()->name)->toBe('Piutang Dagang');
});
