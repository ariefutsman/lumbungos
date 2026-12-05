<?php

declare(strict_types=1);

use App\Domain\Accounting\Actions\SaveOpeningBalancesAction;
use App\Domain\Accounting\Enums\JournalOrigin;
use App\Domain\Accounting\Enums\JournalStatus;
use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Accounting\Services\LedgerService;
use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Models\Branch;
use Carbon\CarbonImmutable;

/*
 * PRD 7.8 bagian 1: saldo awal akun neraca, selisih otomatis ke Saldo Awal Ekuitas (D-032).
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Jakarta'));
    $this->company = $this->createCompany();
    $this->owner = $this->ownerOf($this->company);
    $this->inCompany($this->company);
    $this->action = app(SaveOpeningBalancesAction::class);
});

function openingLines(array $rows): array
{
    return array_map(fn (array $row): array => [
        'account_id' => test()->accountId($row[0]),
        'debit' => $row[1],
        'credit' => $row[2],
    ], $rows);
}

it('membuat jurnal saldo awal dengan selisih ke Saldo Awal Ekuitas', function () {
    $journal = $this->action->execute($this->owner, [
        'branch_id' => $this->branchId(),
        'date' => '2026-11-30',
        'lines' => openingLines([
            ['1-1101', '5000000', ''],
            ['1-1201', '20000000', ''],
            ['1-2100', '7500000', ''],
            ['2-1800', '', '2500000'],
            ['1-1300', '', ''],
        ]),
    ]);

    expect($journal->origin)->toBe(JournalOrigin::OpeningBalance)
        ->and($journal->status)->toBe(JournalStatus::Posted)
        ->and($journal->lines()->count())->toBe(5);

    $equity = $journal->lines()->where('account_id', $this->accountId('3-9000'))->first();

    expect($equity->credit->toDecimalString())->toBe('30000000.00')
        ->and(app(LedgerService::class)->trialBalance(CarbonImmutable::parse('2026-11-30'))->isBalanced())->toBeTrue();
});

it('mendebit Saldo Awal Ekuitas bila kredit lebih besar', function () {
    $journal = $this->action->execute($this->owner, [
        'branch_id' => $this->branchId(),
        'date' => '2026-11-30',
        'lines' => openingLines([
            ['1-1101', '1000', ''],
            ['2-1100', '', '4000'],
        ]),
    ]);

    expect($journal->lines()->where('account_id', $this->accountId('3-9000'))->first()->debit->toDecimalString())->toBe('3000.00');
});

it('tidak menambah baris ekuitas bila sudah seimbang', function () {
    $journal = $this->action->execute($this->owner, [
        'branch_id' => $this->branchId(),
        'date' => '2026-11-30',
        'lines' => openingLines([
            ['1-1101', '1000', ''],
            ['3-1000', '', '1000'],
        ]),
    ]);

    expect($journal->lines()->where('account_id', $this->accountId('3-9000'))->exists())->toBeFalse();
});

it('menyimpan ulang dengan membalik jurnal saldo awal lama', function () {
    $first = $this->action->execute($this->owner, [
        'branch_id' => $this->branchId(),
        'date' => '2026-11-30',
        'lines' => openingLines([['1-1101', '1000', '']]),
    ]);

    $second = $this->action->execute($this->owner, [
        'branch_id' => $this->branchId(),
        'date' => '2026-11-30',
        'lines' => openingLines([['1-1101', '2500', '']]),
    ]);

    expect($first->fresh()->status)->toBe(JournalStatus::Void)
        ->and($second->status)->toBe(JournalStatus::Posted)
        ->and(Journal::query()->where('origin', JournalOrigin::OpeningBalance->value)->where('status', 'posted')->count())->toBe(1);

    $kas = collect(app(LedgerService::class)->trialBalance(CarbonImmutable::parse('2026-12-31'))->rows)
        ->first(fn ($row) => $row->account->code === '1-1101');

    expect($kas->balance->toDecimalString())->toBe('2500.00');
});

it('mengosongkan saldo awal bila semua baris nol', function () {
    $first = $this->action->execute($this->owner, [
        'branch_id' => $this->branchId(),
        'date' => '2026-11-30',
        'lines' => openingLines([['1-1101', '1000', '']]),
    ]);

    $result = $this->action->execute($this->owner, [
        'branch_id' => $this->branchId(),
        'date' => '2026-11-30',
        'lines' => openingLines([['1-1101', '', '']]),
    ]);

    expect($result)->toBeNull()
        ->and($first->fresh()->status)->toBe(JournalStatus::Void)
        ->and(app(LedgerService::class)->trialBalance(CarbonImmutable::parse('2026-12-31'))->rows)->toBe([]);
});

it('memisahkan saldo awal per cabang', function () {
    $bandung = Branch::query()->create(['code' => 'BDG', 'name' => 'Bandung']);

    $this->action->execute($this->owner, ['branch_id' => $this->branchId(), 'date' => '2026-11-30', 'lines' => openingLines([['1-1101', '1000', '']])]);
    $this->action->execute($this->owner, ['branch_id' => $bandung->id, 'date' => '2026-11-30', 'lines' => openingLines([['1-1101', '500', '']])]);

    expect(Journal::query()->where('origin', JournalOrigin::OpeningBalance->value)->where('status', 'posted')->count())->toBe(2);
});

it('menolak akun laba rugi', function () {
    $this->action->execute($this->owner, [
        'branch_id' => $this->branchId(),
        'date' => '2026-11-30',
        'lines' => openingLines([['4-1000', '', '1000']]),
    ]);
})->throws(AccountingException::class, 'saldo awal hanya untuk akun neraca');

it('menolak akun Saldo Awal Ekuitas diisi manual', function () {
    $this->action->execute($this->owner, [
        'branch_id' => $this->branchId(),
        'date' => '2026-11-30',
        'lines' => openingLines([['3-9000', '', '1000']]),
    ]);
})->throws(AccountingException::class, 'saldo awal hanya untuk akun neraca');

it('menolak akun yang sama dua kali', function () {
    $this->action->execute($this->owner, [
        'branch_id' => $this->branchId(),
        'date' => '2026-11-30',
        'lines' => openingLines([['1-1101', '1000', ''], ['1-1101', '500', '']]),
    ]);
})->throws(AccountingException::class, 'muncul lebih dari sekali');

it('menolak cabang yang tidak boleh diakses user', function () {
    $bandung = Branch::query()->create(['code' => 'BDG', 'name' => 'Bandung']);
    $accountant = $this->addMember($this->company, CompanyRole::Accountant, [$bandung->id]);
    $this->inCompany($this->company);

    $this->action->execute($accountant, [
        'branch_id' => $this->branchId(),
        'date' => '2026-11-30',
        'lines' => openingLines([['1-1101', '1000', '']]),
    ]);
})->throws(AccountingException::class, 'Cabang tidak valid');
