<?php

declare(strict_types=1);

namespace App\Domain\Accounting\Services;

use App\Domain\Accounting\Enums\AccountMappingKey;
use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\AccountMapping;

/**
 * Akun default per perusahaan (PRD 6.3). Kode akun tidak pernah di-hardcode di logika transaksi.
 */
final class AccountMappingService
{
    public function accountId(AccountMappingKey $key): ?int
    {
        $id = AccountMapping::query()->where('key', $key->value)->value('account_id');

        return $id === null ? null : (int) $id;
    }

    public function account(AccountMappingKey $key): Account
    {
        $id = $this->accountId($key);
        $account = $id === null ? null : Account::query()->find($id);

        if ($account === null) {
            throw AccountingException::make('mapping_missing', ['key' => $key->label()]);
        }

        return $account;
    }

    /**
     * @return array<string, int> kunci mapping → account_id
     */
    public function all(): array
    {
        return AccountMapping::query()
            ->pluck('account_id', 'key')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();
    }

    public function isMapped(Account $account): bool
    {
        return AccountMapping::query()->where('account_id', $account->getKey())->exists();
    }
}
