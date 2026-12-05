<?php

declare(strict_types=1);

namespace App\Domain\CashBank\Enums;

enum CashBankType: string
{
    case Cash = 'cash';
    case Bank = 'bank';

    public function label(): string
    {
        return __('master.cash_bank_type.'.$this->value);
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $case): array => [$case->value => $case->label()])->all();
    }
}
