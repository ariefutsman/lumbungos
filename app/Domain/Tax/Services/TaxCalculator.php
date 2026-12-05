<?php

declare(strict_types=1);

namespace App\Domain\Tax\Services;

use App\Domain\Tax\DTOs\TaxDocumentInput;
use App\Domain\Tax\DTOs\TaxLineInput;
use App\Domain\Tax\DTOs\TaxLineResult;
use App\Domain\Tax\DTOs\TaxRateData;
use App\Domain\Tax\DTOs\TaxResult;
use App\Domain\Tax\Enums\TaxType;
use App\Domain\Tax\Exceptions\TaxException;
use App\Support\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;

/**
 * Perhitungan PPN & PPh per dokumen (PRD 9.3).
 *
 * 1. Nilai bersih baris = jumlah − diskon baris; diskon dokumen dibagi proporsional ke semua baris (D-038).
 * 2. Exclusive: DPP = nilai bersih; PPN = bulat(DPP × tarif × pengali DPP), dihitung sekali dari total DPP baris kena PPN.
 *    Inclusive: DPP = bulat(total / (1 + tarif × pengali DPP)); PPN = total − DPP (D-039).
 * 3. PPh = bulat(DPP baris yang dikenai PPh × tarif × pengali), bukan dari nilai termasuk PPN.
 * 4. Tanpa PPN bila penjual bukan PKP, tidak ada tarif PPN, atau baris tidak kena PPN.
 * 5. Rincian per baris dibagi proporsional; sisa pembulatan masuk baris terbesar sehingga jumlahnya = total dokumen.
 *
 * Semua hitungan memakai pecahan/desimal tepat (brick/math), tanpa float.
 */
final class TaxCalculator
{
    public function calculate(TaxDocumentInput $input): TaxResult
    {
        $this->validate($input);

        $rounding = $input->rounding;
        $vatRate = $input->chargesVat ? $input->vatRate : null;
        $withholdingRate = $input->withholdingRate;
        $lines = array_values($input->lines);

        // 1. Nilai bersih per baris setelah diskon baris dan bagian diskon dokumen.
        $nets = array_map(fn (TaxLineInput $line): BigDecimal => $line->net()->getAmount(), $lines);
        $documentDiscounts = ProportionalAllocator::allocate($input->documentDiscount->getAmount(), $nets, Money::SCALE);
        $afters = [];

        foreach ($nets as $index => $net) {
            $afters[$index] = $net->minus($documentDiscounts[$index]);
        }

        $taxable = $vatRate === null
            ? []
            : array_filter($afters, fn (BigDecimal $after, int $index): bool => $lines[$index]->vatApplicable, ARRAY_FILTER_USE_BOTH);
        $taxableTotal = $this->sum($taxable);

        // 2. DPP dan PPN.
        $dpps = $afters;
        $vats = array_map(fn (): BigDecimal => BigDecimal::zero(), $afters);
        $vatTotal = BigDecimal::zero();
        $taxableDpp = $taxableTotal;

        if ($vatRate !== null && $taxable !== []) {
            $factor = $vatRate->effectiveFactor();

            if ($input->pricesIncludeVat) {
                $taxableDpp = $rounding->apply(BigRational::of($taxableTotal)->dividedBy(BigRational::one()->plus($factor)));
                $vatTotal = $taxableTotal->minus($taxableDpp);

                foreach (ProportionalAllocator::allocate($taxableDpp, $taxable, $rounding->precision) as $index => $dpp) {
                    $dpps[$index] = $dpp;
                    $vats[$index] = $afters[$index]->minus($dpp);
                }
            } else {
                $vatTotal = $rounding->apply(BigRational::of($taxableTotal)->multipliedBy($factor));

                foreach (ProportionalAllocator::allocate($vatTotal, $taxable, $rounding->precision) as $index => $vat) {
                    $vats[$index] = $vat;
                }
            }
        }

        // DPP pajak (DPP nilai lain) untuk faktur pajak, 2 desimal.
        $vatBases = array_map(fn (): BigDecimal => BigDecimal::zero(), $afters);
        $vatBaseTotal = BigDecimal::zero();

        if ($vatRate !== null && $taxable !== []) {
            $vatBaseTotal = BigRational::of($taxableDpp)->multipliedBy($vatRate->multiplier())->toScale(Money::SCALE, RoundingMode::HalfUp);
            $taxableDpps = array_intersect_key($dpps, $taxable);

            foreach (ProportionalAllocator::allocate($vatBaseTotal, $taxableDpps, Money::SCALE) as $index => $base) {
                $vatBases[$index] = $base;
            }
        }

        // 3. PPh dari DPP.
        $withholdingBases = array_map(fn (): BigDecimal => BigDecimal::zero(), $afters);
        $withholdings = $withholdingBases;
        $withholdingBaseTotal = BigDecimal::zero();
        $withholdingTotal = BigDecimal::zero();

        if ($withholdingRate !== null) {
            $subject = array_filter($dpps, fn (BigDecimal $dpp, int $index): bool => $lines[$index]->withholdingApplicable, ARRAY_FILTER_USE_BOTH);

            if ($subject !== []) {
                $withholdingBaseTotal = $this->sum($subject);
                $withholdingTotal = $rounding->apply(BigRational::of($withholdingBaseTotal)->multipliedBy($withholdingRate->effectiveFactor()));

                foreach ($subject as $index => $dpp) {
                    $withholdingBases[$index] = $dpp;
                }

                foreach (ProportionalAllocator::allocate($withholdingTotal, $subject, $rounding->precision) as $index => $amount) {
                    $withholdings[$index] = $amount;
                }
            }
        }

        $results = [];

        foreach ($lines as $index => $line) {
            $results[] = new TaxLineResult(
                key: $line->key ?? $index,
                amount: $line->amount,
                discount: $line->discount->plus($documentDiscounts[$index]),
                dpp: Money::of($dpps[$index]),
                vatBase: Money::of($vatBases[$index]),
                vat: Money::of($vats[$index]),
                withholdingBase: Money::of($withholdingBases[$index]),
                withholding: Money::of($withholdings[$index]),
            );
        }

        return new TaxResult(
            subtotal: Money::sum(array_map(fn (TaxLineInput $line): Money => $line->amount, $lines)),
            lineDiscount: Money::sum(array_map(fn (TaxLineInput $line): Money => $line->discount, $lines)),
            documentDiscount: $input->documentDiscount,
            dpp: Money::of($this->sum($dpps)),
            vatBase: Money::of($vatBaseTotal),
            vat: Money::of($vatTotal),
            withholdingBase: Money::of($withholdingBaseTotal),
            withholding: Money::of($withholdingTotal),
            lines: $results,
            vatRate: $vatRate,
            withholdingRate: $withholdingRate,
        );
    }

    private function validate(TaxDocumentInput $input): void
    {
        $this->ensureRateType($input->vatRate, fn (TaxType $type): bool => $type === TaxType::Vat, 'vat_rate_type');
        $this->ensureRateType($input->withholdingRate, fn (TaxType $type): bool => $type->isWithholding(), 'withholding_rate_type');

        $netTotal = Money::zero();

        foreach ($input->lines as $line) {
            if ($line->amount->isNegative() || $line->discount->isNegative()) {
                throw TaxException::make('negative_amount');
            }

            if ($line->discount->isGreaterThan($line->amount)) {
                throw TaxException::make('discount_exceeds_amount');
            }

            $netTotal = $netTotal->plus($line->net());
        }

        if ($input->documentDiscount->isNegative()) {
            throw TaxException::make('negative_amount');
        }

        if ($input->documentDiscount->isGreaterThan($netTotal)) {
            throw TaxException::make('discount_exceeds_amount');
        }
    }

    /**
     * @param  callable(TaxType): bool  $allowed
     */
    private function ensureRateType(?TaxRateData $rate, callable $allowed, string $error): void
    {
        if ($rate !== null && ! $allowed($rate->type)) {
            throw TaxException::make($error, ['code' => $rate->code]);
        }
    }

    /**
     * @param  array<array-key, BigDecimal>  $values
     */
    private function sum(array $values): BigDecimal
    {
        return $values === [] ? BigDecimal::zero() : BigDecimal::sum(...array_values($values));
    }
}
