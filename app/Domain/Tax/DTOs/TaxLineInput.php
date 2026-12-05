<?php

declare(strict_types=1);

namespace App\Domain\Tax\DTOs;

use App\Support\Money\Money;

/**
 * Satu baris dokumen untuk TaxCalculator.
 *
 * `amount` = qty × harga sebelum diskon, mengikuti mode harga dokumen (termasuk/belum termasuk PPN).
 */
final readonly class TaxLineInput
{
    public Money $discount;

    public function __construct(
        public Money $amount,
        ?Money $discount = null,
        public bool $vatApplicable = true,
        public bool $withholdingApplicable = true,
        public int|string|null $key = null,
    ) {
        $this->discount = $discount ?? Money::zero();
    }

    /**
     * Baris dari qty (DECIMAL 20,4) × harga satuan, dibulatkan HALF_UP ke 2 desimal.
     */
    public static function fromQuantity(
        string $quantity,
        Money $unitPrice,
        ?Money $discount = null,
        bool $vatApplicable = true,
        bool $withholdingApplicable = true,
        int|string|null $key = null,
    ): self {
        return new self($unitPrice->multipliedBy($quantity), $discount, $vatApplicable, $withholdingApplicable, $key);
    }

    public function net(): Money
    {
        return $this->amount->minus($this->discount);
    }
}
