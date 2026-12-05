<?php

declare(strict_types=1);

namespace App\Domain\CashBank\Services;

use App\Domain\Accounting\Enums\AccountType;
use App\Domain\Accounting\Models\Account;
use App\Domain\CashBank\Enums\CashBankType;
use App\Domain\CashBank\Models\CashBankAccount;

/**
 * Bantuan form rekening kas/bank: induk akun bawaan, saran kode akun, dan akun kas/bank yang belum punya detail.
 */
final class CashBankAccountService
{
    /**
     * Header induk bawaan: induk dari rekening lain bertipe sama (mis. "Bank" untuk rekening bank).
     */
    public function defaultParentId(CashBankType $type): ?int
    {
        return CashBankAccount::query()
            ->where('cash_bank_accounts.type', $type->value)
            ->join('accounts', 'accounts.id', '=', 'cash_bank_accounts.account_id')
            ->orderBy('cash_bank_accounts.id')
            ->value('accounts.parent_id');
    }

    /**
     * Kode berikutnya di bawah induk: anak terakhir + 1 (1-1201 → 1-1202), atau kode induk + 1 (1-1200 → 1-1201).
     */
    public function suggestCode(int $parentId): ?string
    {
        $parent = Account::query()->find($parentId);

        if ($parent === null) {
            return null;
        }

        $last = Account::query()
            ->withTrashed()
            ->where('parent_id', $parent->id)
            ->orderByRaw('code COLLATE "C" DESC')
            ->value('code');

        $candidate = $this->increment($last ?? $parent->code);

        for ($i = 0; $candidate !== null && $i < 100; $i++) {
            if (Account::query()->where('code', $candidate)->doesntExist()) {
                return $candidate;
            }

            $candidate = $this->increment($candidate);
        }

        return null;
    }

    /**
     * Header aset yang boleh menjadi induk rekening baru.
     *
     * @return array<int, string>
     */
    public function parentOptions(): array
    {
        return Account::query()
            ->headers()
            ->where('type', AccountType::Asset->value)
            ->orderByRaw('code COLLATE "C"')
            ->get()
            ->mapWithKeys(fn (Account $account): array => [$account->id => $account->label()])
            ->all();
    }

    /**
     * Akun COA kas/bank yang aktif dan belum punya detail rekening.
     *
     * @return array<int, string>
     */
    public function unlinkedAccountOptions(): array
    {
        return Account::query()
            ->postable()
            ->where('is_cash_bank', true)
            ->whereNotIn('id', CashBankAccount::query()->select('account_id'))
            ->orderByRaw('code COLLATE "C"')
            ->get()
            ->mapWithKeys(fn (Account $account): array => [$account->id => $account->label()])
            ->all();
    }

    private function increment(string $code): ?string
    {
        if (! preg_match('/^(.*?)(\d+)$/', $code, $matches)) {
            return null;
        }

        $next = (string) ((int) $matches[2] + 1);

        if (strlen($next) > strlen($matches[2])) {
            return null;
        }

        return $matches[1].str_pad($next, strlen($matches[2]), '0', STR_PAD_LEFT);
    }
}
