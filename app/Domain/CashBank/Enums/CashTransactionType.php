<?php

declare(strict_types=1);

namespace App\Domain\CashBank\Enums;

use App\Domain\Accounting\Enums\DocumentType;

/**
 * Jenis transaksi kas & bank (PRD 7.4).
 */
enum CashTransactionType: string
{
    case In = 'in';
    case Out = 'out';
    case Transfer = 'transfer';

    public function label(): string
    {
        return __('cash.type.'.$this->value);
    }

    public function documentType(): DocumentType
    {
        return match ($this) {
            self::In => DocumentType::CashIn,
            self::Out => DocumentType::CashOut,
            self::Transfer => DocumentType::CashTransfer,
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $case): array => [$case->value => $case->label()])->all();
    }
}
