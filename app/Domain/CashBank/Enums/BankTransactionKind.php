<?php

declare(strict_types=1);

namespace App\Domain\CashBank\Enums;

/**
 * Jenis transaksi yang bisa dibuat langsung dari baris mutasi bank (PRD 10.2).
 */
enum BankTransactionKind: string
{
    case CashIn = 'cash_in';
    case CashOut = 'cash_out';
    case Receipt = 'receipt';
    case SupplierPayment = 'supplier_payment';

    public function label(): string
    {
        return __('bank.transaction_kind.'.$this->value);
    }

    public function isIncoming(): bool
    {
        return $this === self::CashIn || $this === self::Receipt;
    }

    /**
     * @return array<string, string>
     */
    public static function options(bool $incoming): array
    {
        return collect(self::cases())
            ->filter(fn (self $case): bool => $case->isIncoming() === $incoming)
            ->mapWithKeys(fn (self $case): array => [$case->value => $case->label()])
            ->all();
    }
}
