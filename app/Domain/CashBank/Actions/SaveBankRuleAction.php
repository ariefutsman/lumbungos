<?php

declare(strict_types=1);

namespace App\Domain\CashBank\Actions;

use App\Domain\Accounting\Models\Account;
use App\Domain\CashBank\Enums\BankRuleDirection;
use App\Domain\CashBank\Exceptions\BankException;
use App\Domain\CashBank\Models\BankRule;

/**
 * Simpan aturan bank: kata kunci, arah, akun lawan (detail & aktif, bukan akun kas/bank), dan prioritas.
 */
final class SaveBankRuleAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data, ?BankRule $rule = null): BankRule
    {
        $rule ??= new BankRule;
        $keyword = trim((string) ($data['keyword'] ?? ''));

        if ($keyword === '') {
            throw BankException::make('rule_keyword_required');
        }

        $account = Account::query()->find((int) ($data['account_id'] ?? 0));

        if ($account === null || $account->is_header || ! $account->is_active || $account->is_cash_bank) {
            throw BankException::make('rule_account_invalid');
        }

        $rule->fill([
            'keyword' => mb_substr($keyword, 0, 100),
            'direction' => BankRuleDirection::tryFrom((string) ($data['direction'] ?? '')) ?? BankRuleDirection::Any,
            'account_id' => $account->id,
            'priority' => max(0, (int) ($data['priority'] ?? 100)),
            'is_active' => (bool) ($data['is_active'] ?? true),
            'notes' => filled($data['notes'] ?? null) ? mb_substr((string) $data['notes'], 0, 255) : null,
        ])->save();

        return $rule;
    }
}
