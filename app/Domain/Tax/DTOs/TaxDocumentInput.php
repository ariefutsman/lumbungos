<?php

declare(strict_types=1);

namespace App\Domain\Tax\DTOs;

use App\Support\Money\Money;

/**
 * Dokumen (faktur, kas keluar, dst.) yang pajaknya dihitung sekaligus (PRD 9.3).
 *
 * - `chargesVat`: penjual adalah PKP sehingga PPN dipungut. Untuk penjualan = status PKP perusahaan (D-036).
 * - `vatRate`: tarif PPN (jenis `vat`), null = tanpa PPN.
 * - `withholdingRate`: tarif PPh yang dipotong (PPh 21/23/4(2)), dihitung dari DPP baris yang ditandai.
 */
final readonly class TaxDocumentInput
{
    public Money $documentDiscount;

    public TaxRounding $rounding;

    /**
     * @param  list<TaxLineInput>  $lines
     */
    public function __construct(
        public array $lines,
        public bool $pricesIncludeVat = false,
        public bool $chargesVat = true,
        public ?TaxRateData $vatRate = null,
        public ?TaxRateData $withholdingRate = null,
        ?Money $documentDiscount = null,
        ?TaxRounding $rounding = null,
    ) {
        $this->documentDiscount = $documentDiscount ?? Money::zero();
        $this->rounding = $rounding ?? new TaxRounding;
    }
}
