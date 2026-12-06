<?php

declare(strict_types=1);

namespace App\Domain\Sales\DTOs;

use App\Domain\Tax\DTOs\TaxResult;
use App\Domain\Tax\Models\TaxRate;

/**
 * Hasil perhitungan faktur: baris siap simpan (atribut `sales_invoice_lines`) dan total pajak dokumen.
 */
final readonly class InvoiceCalculation
{
    /**
     * @param  list<array<string, mixed>>  $lines
     */
    public function __construct(
        public array $lines,
        public TaxResult $tax,
        public ?TaxRate $vatRate,
        public ?TaxRate $withholdingRate,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function totals(): array
    {
        return [
            'subtotal' => $this->tax->subtotal,
            'line_discount' => $this->tax->lineDiscount,
            'document_discount' => $this->tax->documentDiscount,
            'dpp' => $this->tax->dpp,
            'vat_base' => $this->tax->vatBase,
            'vat' => $this->tax->vat,
            'withholding_base' => $this->tax->withholdingBase,
            'withholding' => $this->tax->withholding,
            'total' => $this->tax->total(),
        ];
    }
}
