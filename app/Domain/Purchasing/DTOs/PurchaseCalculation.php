<?php

declare(strict_types=1);

namespace App\Domain\Purchasing\DTOs;

use App\Domain\Tax\Models\TaxRate;
use App\Support\Money\Money;

/**
 * Hasil perhitungan faktur pembelian: baris siap simpan (atribut `purchase_invoice_lines`) dan total dokumen.
 */
final readonly class PurchaseCalculation
{
    /**
     * @param  list<array<string, mixed>>  $lines
     * @param  array<string, Money>  $totals
     */
    public function __construct(
        public array $lines,
        public array $totals,
        public bool $vatCapitalized,
        public ?TaxRate $vatRate,
        public ?TaxRate $withholdingRate,
    ) {}
}
