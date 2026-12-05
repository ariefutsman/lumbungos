<?php

declare(strict_types=1);

namespace App\Domain\Tax\DTOs;

use App\Support\Money\Money;

/**
 * Hasil perhitungan pajak satu dokumen.
 *
 * - `dpp`: Dasar Pengenaan Pajak seluruh baris (= pendapatan/biaya bersih, tanpa PPN).
 * - `vatBase`: DPP pajak (DPP baris kena PPN × pengali DPP), dicetak di faktur pajak.
 * - `total`: DPP + PPN (nilai tagihan). `amountDue`: total − PPh yang dipotong lawan transaksi.
 */
final readonly class TaxResult
{
    /**
     * @param  list<TaxLineResult>  $lines
     */
    public function __construct(
        public Money $subtotal,
        public Money $lineDiscount,
        public Money $documentDiscount,
        public Money $dpp,
        public Money $vatBase,
        public Money $vat,
        public Money $withholdingBase,
        public Money $withholding,
        public array $lines,
        public ?TaxRateData $vatRate,
        public ?TaxRateData $withholdingRate,
    ) {}

    public function discountTotal(): Money
    {
        return $this->lineDiscount->plus($this->documentDiscount);
    }

    public function total(): Money
    {
        return $this->dpp->plus($this->vat);
    }

    public function amountDue(): Money
    {
        return $this->total()->minus($this->withholding);
    }
}
