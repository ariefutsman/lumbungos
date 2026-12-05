<?php

declare(strict_types=1);

use App\Domain\Accounting\Actions\DeleteAccountAction;
use App\Domain\Accounting\Actions\SaveAccountAction;
use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\Account;
use App\Domain\CashBank\Actions\DeleteCashBankAccountAction;
use App\Domain\CashBank\Actions\SaveCashBankAccountAction;
use App\Domain\CashBank\Enums\CashBankType;
use App\Domain\CashBank\Models\CashBankAccount;
use App\Domain\CashBank\Services\CashBankAccountService;
use App\Domain\Shared\Exceptions\MasterDataException;
use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Plan;
use App\Domain\Tenancy\Services\CurrentCompany;

/*
 * PRD 7.1: rekening kas & bank = akun COA `is_cash_bank` + detail rekening (D-041).
 */

beforeEach(function () {
    $this->company = $this->createCompany();
    $this->company->subscriptions()->update(['plan_id' => Plan::query()->where('code', 'bisnis')->value('id')]);
    $this->inCompany($this->company);
    $this->save = app(SaveCashBankAccountAction::class);
});

it('membuat akun COA baru di bawah header dengan kode yang disarankan', function () {
    $service = app(CashBankAccountService::class);
    $parentId = $service->defaultParentId(CashBankType::Bank);

    expect($parentId)->toBe($this->accountId('1-1200'))
        ->and($service->suggestCode($parentId))->toBe('1-1202');

    $bank = $this->save->execute([
        'type' => 'bank',
        'account_source' => 'new',
        'parent_id' => $parentId,
        'code' => '1-1202',
        'name' => 'Bank BCA 1234',
        'bank_name' => 'BCA',
        'account_number' => '1234567890',
        'account_holder' => 'Toko Maju',
    ]);

    expect($bank->account->code)->toBe('1-1202')
        ->and($bank->account->parent_id)->toBe($parentId)
        ->and($bank->account->is_cash_bank)->toBeTrue()
        ->and($bank->account->is_header)->toBeFalse()
        ->and($bank->type)->toBe(CashBankType::Bank)
        ->and($service->suggestCode($parentId))->toBe('1-1203');
});

it('menautkan akun kas/bank yang sudah ada dan menolak tautan ganda', function () {
    $account = app(SaveAccountAction::class)->execute([
        'parent_id' => $this->accountId('1-1100'), 'code' => '1-1103', 'name' => 'Kas Toko', 'type' => 'asset', 'is_cash_bank' => true,
    ]);

    expect(app(CashBankAccountService::class)->unlinkedAccountOptions())->toBe([$account->id => '1-1103 · Kas Toko']);

    $cash = $this->save->execute(['type' => 'cash', 'account_source' => 'existing', 'account_id' => $account->id]);

    expect($cash->account_id)->toBe($account->id)
        ->and(fn () => $this->save->execute(['type' => 'cash', 'account_source' => 'existing', 'account_id' => $account->id]))
        ->toThrow(MasterDataException::class, 'Akun ini sudah punya detail rekening.')
        ->and(fn () => $this->save->execute(['type' => 'cash', 'account_source' => 'existing', 'account_id' => $this->accountId('6-2000')]))
        ->toThrow(MasterDataException::class);
});

it('mewajibkan nama bank untuk rekening bank', function () {
    expect(fn () => $this->save->execute([
        'type' => 'bank', 'parent_id' => $this->accountId('1-1200'), 'code' => '1-1202', 'name' => 'Bank X',
    ]))->toThrow(MasterDataException::class, 'Nama bank wajib diisi');

    expect(Account::query()->where('code', '1-1202')->exists())->toBeFalse();
});

it('mengubah nama dan status aktif lewat akun COA-nya', function () {
    $bank = CashBankAccount::query()->whereHas('account', fn ($query) => $query->where('code', '1-1201'))->sole();

    $this->save->execute(['type' => 'bank', 'name' => 'Bank Mandiri Operasional', 'bank_name' => 'Mandiri', 'is_active' => false], $bank);

    expect($bank->account->fresh()->name)->toBe('Bank Mandiri Operasional')
        ->and($bank->account->fresh()->is_active)->toBeFalse()
        ->and($bank->account->fresh()->code)->toBe('1-1201');
});

it('melindungi akun COA rekening dari penghapusan dan pencabutan tanda kas/bank', function () {
    $account = Account::query()->where('code', '1-1102')->sole();

    expect(app(DeleteAccountAction::class)->blockingReason($account))->toBe('account_in_use')
        ->and(fn () => app(SaveAccountAction::class)->execute([...$account->only(['parent_id', 'code', 'name']), 'type' => 'asset', 'is_cash_bank' => false], $account))
        ->toThrow(AccountingException::class, 'terhubung ke rekening kas/bank');

    app(DeleteCashBankAccountAction::class)->execute(CashBankAccount::query()->where('account_id', $account->id)->sole());

    expect(Account::query()->whereKey($account->id)->exists())->toBeTrue()
        ->and(app(DeleteAccountAction::class)->blockingReason($account->fresh()))->toBeNull();
});

it('hanya menampilkan rekening bersama dan rekening cabang yang boleh diakses', function () {
    $bandung = Branch::query()->create(['code' => 'BDG', 'name' => 'Bandung']);
    $this->save->execute(['type' => 'cash', 'parent_id' => $this->accountId('1-1100'), 'code' => '1-1103', 'name' => 'Kas Bandung', 'branch_id' => $bandung->id]);
    $this->save->execute(['type' => 'cash', 'parent_id' => $this->accountId('1-1100'), 'code' => '1-1104', 'name' => 'Kas Pusat', 'branch_id' => $this->branchId()]);

    $cashier = $this->addMember($this->company, CompanyRole::Cashier, [$bandung->id]);
    app(CurrentCompany::class)->set($this->company);

    $codes = CashBankAccount::query()->accessibleBy($cashier)->with('account')->get()->pluck('account.code')->sort()->values()->all();

    expect($codes)->toBe(['1-1101', '1-1102', '1-1103', '1-1201']);
});
