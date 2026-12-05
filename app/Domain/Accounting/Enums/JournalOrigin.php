<?php

declare(strict_types=1);

namespace App\Domain\Accounting\Enums;

/**
 * Asal jurnal: jurnal umum manual, saldo awal, pembalik, atau dokumen sumber (faktur, pembayaran, dst.).
 */
enum JournalOrigin: string
{
    case Manual = 'manual';
    case OpeningBalance = 'opening_balance';
    case Reversal = 'reversal';
    case Document = 'document';

    public function label(): string
    {
        return __('accounting.journal_origin.'.$this->value);
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $case): array => [$case->value => $case->label()])->all();
    }
}
