<?php

declare(strict_types=1);

namespace App\Domain\CashBank\Actions;

use App\Domain\Accounting\Actions\SaveAccountAction;
use App\Domain\Accounting\Enums\AccountType;
use App\Domain\Accounting\Models\Account;
use App\Domain\CashBank\Enums\CashBankType;
use App\Domain\CashBank\Models\CashBankAccount;
use App\Domain\Shared\Exceptions\MasterDataException;
use App\Domain\Shared\Support\MasterCode;
use App\Domain\Tenancy\Models\Branch;
use Illuminate\Support\Facades\DB;

/**
 * Membuat/mengubah rekening kas/bank (PRD 7.1, D-041).
 *
 * Rekening baru: `account_source = new` membuat akun COA detail `is_cash_bank` di bawah header aset yang dipilih
 * (lewat SaveAccountAction, sehingga semua aturan COA berlaku); `account_source = existing` menautkan akun kas/bank
 * yang sudah ada dan belum punya detail. Nama dan status aktif rekening adalah milik akun COA-nya.
 */
final class SaveCashBankAccountAction
{
    public function __construct(private readonly SaveAccountAction $saveAccount) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data, ?CashBankAccount $cashBank = null): CashBankAccount
    {
        return DB::transaction(function () use ($data, $cashBank): CashBankAccount {
            $type = CashBankType::tryFrom((string) ($data['type'] ?? '')) ?? throw MasterDataException::make('cash_bank_type_required');
            $cashBank ??= new CashBankAccount;

            $account = $cashBank->exists
                ? $this->updateAccount($cashBank->account, $data)
                : $this->resolveAccount($data);

            $branchId = blank($data['branch_id'] ?? null) ? null : (Branch::query()->find((int) $data['branch_id'])?->id
                ?? throw MasterDataException::make('branch_invalid'));

            $bankName = MasterCode::text($data['bank_name'] ?? null);

            if ($type === CashBankType::Bank && $bankName === null) {
                throw MasterDataException::make('bank_name_required');
            }

            $cashBank->fill([
                'account_id' => $account->id,
                'type' => $type,
                'bank_name' => $bankName,
                'account_number' => MasterCode::text($data['account_number'] ?? null),
                'account_holder' => MasterCode::text($data['account_holder'] ?? null),
                'branch_id' => $branchId,
                'notes' => MasterCode::text($data['notes'] ?? null),
            ])->save();

            return $cashBank->load('account');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveAccount(array $data): Account
    {
        if (($data['account_source'] ?? 'new') === 'existing') {
            $account = Account::query()->postable()->where('is_cash_bank', true)->find((int) ($data['account_id'] ?? 0));

            if ($account === null) {
                throw MasterDataException::make('cash_bank_account_invalid');
            }

            if (CashBankAccount::query()->where('account_id', $account->id)->exists()) {
                throw MasterDataException::make('cash_bank_account_linked');
            }

            return $account;
        }

        return $this->saveAccount->execute([
            'parent_id' => $data['parent_id'] ?? null,
            'code' => $data['code'] ?? null,
            'name' => $data['name'] ?? null,
            'type' => AccountType::Asset->value,
            'is_header' => false,
            'is_active' => (bool) ($data['is_active'] ?? true),
            'is_cash_bank' => true,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function updateAccount(Account $account, array $data): Account
    {
        return $this->saveAccount->execute([
            'parent_id' => $account->parent_id,
            'code' => $account->code,
            'name' => $data['name'] ?? $account->name,
            'type' => $account->type->value,
            'normal_balance' => $account->normal_balance->value,
            'is_header' => false,
            'is_active' => (bool) ($data['is_active'] ?? $account->is_active),
            'is_cash_bank' => true,
            'description' => $account->description,
        ], $account);
    }
}
