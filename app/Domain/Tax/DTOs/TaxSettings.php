<?php

declare(strict_types=1);

namespace App\Domain\Tax\DTOs;

/**
 * Pengaturan pajak perusahaan (PRD 9.1), disimpan di `company_settings` dengan awalan `tax.`.
 */
final readonly class TaxSettings
{
    public function __construct(
        public bool $isPkp = false,
        public bool $pricesIncludeVat = false,
        public bool $pphFinalUmkmEnabled = false,
        public ?int $defaultVatRateId = null,
        public TaxRounding $rounding = new TaxRounding,
    ) {}
}
