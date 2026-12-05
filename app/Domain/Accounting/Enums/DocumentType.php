<?php

declare(strict_types=1);

namespace App\Domain\Accounting\Enums;

/**
 * Jenis dokumen bernomor (PRD 6.4).
 */
enum DocumentType: string
{
    case Journal = 'JV';
    case SalesOrder = 'SO';
    case SalesInvoice = 'INV';
    case SalesReturn = 'SR';
    case Receipt = 'RCV';
    case PurchaseOrder = 'PO';
    case PurchaseInvoice = 'BILL';
    case PurchaseReturn = 'PR';
    case Payment = 'PAY';
    case CashIn = 'CI';
    case CashOut = 'CO';
    case CashTransfer = 'TRF';
    case StockAdjustment = 'ADJ';
    case StockTransfer = 'ST';
    case StockOpname = 'OP';

    public function label(): string
    {
        return __('accounting.document_type.'.$this->value);
    }

    /**
     * Format bawaan saat onboarding, mis. `INV/{BRANCH}/{YYYY}/{MM}/{SEQ:5}` → INV/PST/2026/12/00001.
     */
    public function defaultFormat(): string
    {
        return $this->value.'/{BRANCH}/{YYYY}/{MM}/{SEQ:5}';
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $case): array => [$case->value => "{$case->value} · {$case->label()}"])->all();
    }
}
