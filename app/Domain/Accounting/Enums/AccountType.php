<?php

declare(strict_types=1);

namespace App\Domain\Accounting\Enums;

/**
 * Tipe akun (PRD 6.2).
 */
enum AccountType: string
{
    case Asset = 'asset';
    case Liability = 'liability';
    case Equity = 'equity';
    case Revenue = 'revenue';
    case Cogs = 'cogs';
    case Expense = 'expense';
    case OtherIncome = 'other_income';
    case OtherExpense = 'other_expense';

    public function label(): string
    {
        return __('accounting.account_type.'.$this->value);
    }

    /**
     * Saldo normal bawaan untuk akun baru. Akun kontra (mis. akumulasi penyusutan) bisa berbeda (DECISIONS D-028).
     */
    public function defaultNormalBalance(): NormalBalance
    {
        return match ($this) {
            self::Asset, self::Cogs, self::Expense, self::OtherExpense => NormalBalance::Debit,
            self::Liability, self::Equity, self::Revenue, self::OtherIncome => NormalBalance::Credit,
        };
    }

    /**
     * Akun neraca (saldo terbawa antar tahun); selain itu akun laba rugi.
     */
    public function isBalanceSheet(): bool
    {
        return in_array($this, [self::Asset, self::Liability, self::Equity], true);
    }

    /**
     * Anak harus bertipe sama dengan induknya, kecuali pendapatan lain & beban lain yang boleh berbagi header (PRD 6.2 grup 7).
     */
    public function canBeChildOf(self $parent): bool
    {
        $nonOperating = [self::OtherIncome, self::OtherExpense];

        return $this === $parent || (in_array($this, $nonOperating, true) && in_array($parent, $nonOperating, true));
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $case): array => [$case->value => $case->label()])->all();
    }
}
