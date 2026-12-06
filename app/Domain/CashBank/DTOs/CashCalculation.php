<?php

declare(strict_types=1);

namespace App\Domain\CashBank\DTOs;

use App\Domain\Tax\Models\TaxRate;
use App\Support\Money\Money;

/**
 * Hasil hitung kas masuk/keluar: baris siap simpan, total header, dan tarif yang dipakai.
 */
final readonly class CashCalculation
{
    /**
     * @param  list<array<string, mixed>>  $lines
     * @param  array<string, Money>  $totals  subtotal, dpp, vat_base, vat, withholding_base, withholding, total, amount
     */
    public function __construct(
        public array $lines,
        public array $totals,
        public bool $vatCapitalized,
        public ?TaxRate $vatRate,
        public ?TaxRate $withholdingRate,
    ) {}
}
