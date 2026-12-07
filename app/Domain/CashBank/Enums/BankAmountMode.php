<?php

declare(strict_types=1);

namespace App\Domain\CashBank\Enums;

/**
 * Cara file mutasi menyajikan nominal (D-094):
 * - `split`: kolom uang masuk (kredit) dan uang keluar (debit) terpisah.
 * - `signed`: satu kolom; negatif = uang keluar.
 * - `flag`: satu kolom nominal + penanda DB/CR (boleh di kolom yang sama, mis. "1.500.000,00 DB").
 */
enum BankAmountMode: string
{
    case Split = 'split';
    case Signed = 'signed';
    case Flag = 'flag';

    public function label(): string
    {
        return __('bank.amount_mode.'.$this->value);
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $case): array => [$case->value => $case->label()])->all();
    }
}
