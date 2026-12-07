<?php

declare(strict_types=1);

namespace App\Domain\CashBank\Enums;

/**
 * Arah mutasi yang dicakup aturan bank: uang masuk, uang keluar, atau keduanya.
 */
enum BankRuleDirection: string
{
    case In = 'in';
    case Out = 'out';
    case Any = 'any';

    public function label(): string
    {
        return __('bank.direction.'.$this->value);
    }

    public function covers(bool $incoming): bool
    {
        return $this === self::Any || ($this === self::In) === $incoming;
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $case): array => [$case->value => $case->label()])->all();
    }
}
