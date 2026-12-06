<?php

declare(strict_types=1);

namespace App\Domain\Sales\Enums;

/**
 * Faktur kredit (piutang), tunai (langsung kas/bank, lunas), atau saldo awal piutang (PRD 7.8, D-062).
 */
enum SalesInvoiceKind: string
{
    case Credit = 'credit';
    case Cash = 'cash';
    case Opening = 'opening';

    public function label(): string
    {
        return __('sales.invoice_kind.'.$this->value);
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $case): array => [$case->value => $case->label()])->all();
    }
}
