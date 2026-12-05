<?php

declare(strict_types=1);

namespace App\Domain\Tax\DTOs;

use App\Domain\Tax\Enums\TaxType;
use App\Domain\Tax\Models\TaxRate;
use Brick\Math\BigDecimal;
use Brick\Math\BigRational;

/**
 * Tarif pajak yang dipakai TaxCalculator, terlepas dari database.
 */
final readonly class TaxRateData
{
    public BigDecimal $rate;

    /**
     * @param  string  $rate  Tarif dalam persen, mis. "12" atau "0.5".
     */
    public function __construct(
        public string $code,
        public TaxType $type,
        string $rate,
        public int $multiplierNumerator = 1,
        public int $multiplierDenominator = 1,
        public ?int $id = null,
    ) {
        $this->rate = BigDecimal::of($rate);
    }

    public static function fromModel(TaxRate $model): self
    {
        return new self(
            code: $model->code,
            type: $model->type,
            rate: (string) $model->rate,
            multiplierNumerator: $model->dpp_multiplier_numerator,
            multiplierDenominator: $model->dpp_multiplier_denominator,
            id: $model->id,
        );
    }

    public function multiplier(): BigRational
    {
        return BigRational::nd($this->multiplierNumerator, $this->multiplierDenominator);
    }

    /**
     * Tarif × pengali DPP sebagai pecahan, mis. 12% × 11/12 = 11/100.
     */
    public function effectiveFactor(): BigRational
    {
        return BigRational::of($this->rate)->dividedBy(100)->multipliedBy($this->multiplier());
    }

    public function isZero(): bool
    {
        return $this->rate->isZero();
    }
}
