<?php

declare(strict_types=1);

use App\Domain\Accounting\Enums\AccountMappingKey;
use App\Domain\Accounting\Enums\DocumentType;
use App\Domain\Accounting\Enums\NormalBalance;
use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\AccountMapping;
use App\Domain\Accounting\Models\DocumentNumberFormat;
use App\Domain\Accounting\Setup\CopyDefaultChartOfAccounts;
use App\Domain\Period\Models\FiscalYear;
use App\Domain\Period\Models\Period;
use Carbon\CarbonImmutable;

/*
 * PRD 4 langkah 2, 4, 5, 6: onboarding menyiapkan COA, akun default, periode, dan penomoran.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Jakarta'));
    $this->company = $this->createCompany();
    $this->inCompany($this->company);
});

it('menyalin template COA lengkap dengan struktur induk', function () {
    $template = CopyDefaultChartOfAccounts::template();

    expect(Account::query()->count())->toBe(count($template));

    $kasBesar = Account::query()->where('code', '1-1101')->firstOrFail();

    expect($kasBesar->parent->code)->toBe('1-1100')
        ->and($kasBesar->parent->parent->code)->toBe('1-1')
        ->and($kasBesar->parent->parent->parent->code)->toBe('1')
        ->and($kasBesar->is_cash_bank)->toBeTrue()
        ->and($kasBesar->is_header)->toBeFalse()
        ->and(Account::query()->where('is_cash_bank', true)->pluck('code')->sort()->values()->all())->toBe(['1-1101', '1-1102', '1-1201']);
});

it('memberi saldo normal kebalikan untuk akun kontra (D-028)', function () {
    $normal = fn (string $code): NormalBalance => Account::query()->where('code', $code)->firstOrFail()->normal_balance;

    expect($normal('1-1101'))->toBe(NormalBalance::Debit)
        ->and($normal('1-2900'))->toBe(NormalBalance::Credit)
        ->and($normal('2-1100'))->toBe(NormalBalance::Credit)
        ->and($normal('3-2000'))->toBe(NormalBalance::Debit)
        ->and($normal('4-1000'))->toBe(NormalBalance::Credit)
        ->and($normal('4-1100'))->toBe(NormalBalance::Debit)
        ->and($normal('4-1200'))->toBe(NormalBalance::Debit)
        ->and($normal('7-1000'))->toBe(NormalBalance::Credit)
        ->and($normal('7-2000'))->toBe(NormalBalance::Debit);
});

it('menandai akun sistem: header teratas, akun default, dan Laba Tahun Berjalan', function () {
    $system = Account::query()->where('is_system', true)->pluck('code');

    expect($system)->toContain('1', '2', '3', '4', '5', '6', '7', '3-4000', '1-1300', '4-1000', '6-6000')
        ->not->toContain('1-1101', '6-1000');
});

it('membuat 21 akun default sesuai PRD 6.3', function () {
    expect(AccountMapping::query()->count())->toBe(count(AccountMappingKey::cases()));

    foreach (AccountMappingKey::cases() as $key) {
        $mapping = AccountMapping::query()->where('key', $key->value)->firstOrFail();

        expect($mapping->account->code)->toBe($key->defaultAccountCode())
            ->and($key->allowedTypes())->toContain($mapping->account->type);
    }
});

it('membuat tahun buku berjalan dengan 12 periode bulanan', function () {
    $year = FiscalYear::query()->sole();

    expect($year->name)->toBe('2026')
        ->and($year->starts_on->toDateString())->toBe('2026-01-01')
        ->and($year->ends_on->toDateString())->toBe('2026-12-31')
        ->and(Period::query()->count())->toBe(12)
        ->and(Period::query()->where('number', 2)->first()->ends_on->toDateString())->toBe('2026-02-28')
        ->and(Period::query()->where('number', 12)->first()->label())->toBe('Desember 2026');
});

it('membuat format penomoran untuk semua jenis dokumen', function () {
    expect(DocumentNumberFormat::query()->count())->toBe(count(DocumentType::cases()))
        ->and(DocumentNumberFormat::query()->where('doc_type', 'INV')->value('format'))->toBe('INV/{BRANCH}/{YYYY}/{MM}/{SEQ:5}');
});

it('memberi tiap perusahaan salinan COA sendiri', function () {
    $other = $this->createCompany();
    $this->inCompany($this->company);

    Account::query()->where('code', '6-9000')->update(['name' => 'Beban Serba-serbi']);

    $this->inCompany($other);

    expect(Account::query()->where('code', '6-9000')->value('name'))->toBe('Beban Lain-lain');
});
