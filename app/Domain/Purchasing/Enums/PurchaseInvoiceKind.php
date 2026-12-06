<?php

declare(strict_types=1);

namespace App\Domain\Purchasing\Enums;

/**
 * Faktur pembelian kredit (utang) atau saldo awal utang (D-069: pembelian tunai = BILL + PAY di hari yang sama).
 */
enum PurchaseInvoiceKind: string
{
    case Credit = 'credit';
    case Opening = 'opening';

    public function label(): string
    {
        return __('purchasing.invoice_kind.'.$this->value);
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $case): array => [$case->value => $case->label()])->all();
    }
}
