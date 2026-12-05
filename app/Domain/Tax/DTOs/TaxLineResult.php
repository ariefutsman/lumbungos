<?php

declare(strict_types=1);

namespace App\Domain\Tax\DTOs;

use App\Support\Money\Money;

/**
 * Rincian pajak per baris (untuk laporan). Jumlah semua baris selalu sama dengan total dokumen.
 */
final readonly class TaxLineResult
{
    public function __construct(
        public int|string|null $key,
        public Money $amount,
        public Money $discount,
        public Money $dpp,
        public Money $vatBase,
        public Money $vat,
        public Money $withholdingBase,
        public Money $withholding,
    ) {}

    /**
     * Nilai baris termasuk PPN (= DPP + PPN).
     */
    public function total(): Money
    {
        return $this->dpp->plus($this->vat);
    }
}
