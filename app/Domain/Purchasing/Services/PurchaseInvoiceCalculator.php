<?php

declare(strict_types=1);

namespace App\Domain\Purchasing\Services;

use App\Domain\Inventory\Enums\ProductType;
use App\Domain\Inventory\Models\Product;
use App\Domain\Inventory\Models\ProductUnit;
use App\Domain\Purchasing\DTOs\PurchaseCalculation;
use App\Domain\Purchasing\Exceptions\PurchasingException;
use App\Domain\Purchasing\Models\Supplier;
use App\Domain\Shared\Exceptions\MasterDataException;
use App\Domain\Shared\Support\NumberInput;
use App\Domain\Tax\DTOs\TaxDocumentInput;
use App\Domain\Tax\DTOs\TaxLineInput;
use App\Domain\Tax\Enums\TaxType;
use App\Domain\Tax\Models\TaxRate;
use App\Domain\Tax\Services\ProportionalAllocator;
use App\Domain\Tax\Services\TaxCalculator;
use App\Domain\Tax\Services\TaxSettingsService;
use App\Support\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * Menghitung baris & pajak faktur pembelian (PRD 7.3, 9.3) dengan TaxCalculator.
 *
 * - PPN dikenakan hanya bila supplier PKP (D-036). Bila perusahaan tidak PKP, PPN masuk harga pokok/beban (D-072).
 * - PPh dipotong perusahaan hanya dari baris jasa (D-058).
 * - Biaya tambahan (ongkir) dibagi proporsional terhadap DPP baris, sisa pembulatan ke baris terbesar (D-073).
 * - `cost_amount` baris = DPP + biaya tambahan (+ PPN bila dikapitalisasi).
 */
final class PurchaseInvoiceCalculator
{
    public function __construct(
        private readonly TaxCalculator $calculator,
        private readonly TaxSettingsService $taxSettings,
    ) {}

    /**
     * @param  array<string, mixed>  $data  prices_include_vat, vat_rate_id, withholding_rate_id, document_discount, additional_cost, lines[]
     */
    public function calculate(array $data, Supplier $supplier, CarbonImmutable $date): PurchaseCalculation
    {
        $settings = $this->taxSettings->get();
        $vatRate = $supplier->is_pkp ? $this->rate($data['vat_rate_id'] ?? null, [TaxType::Vat], $date) : null;
        $withholdingRate = $this->rate($data['withholding_rate_id'] ?? null, [TaxType::Pph23, TaxType::Pph42], $date);

        $rows = array_values(array_filter((array) ($data['lines'] ?? []), fn (mixed $row): bool => is_array($row) && filled($row['product_id'] ?? null)));

        if ($rows === []) {
            throw PurchasingException::make('lines_required');
        }

        $lines = [];
        $inputs = [];

        foreach ($rows as $index => $row) {
            $product = Product::query()->with('category')->find((int) $row['product_id']);

            if ($product === null || ! $product->is_active) {
                throw PurchasingException::make('product_invalid');
            }

            $ratio = ProductUnit::query()->where('product_id', $product->id)->where('unit_id', (int) ($row['unit_id'] ?? 0))->value('ratio')
                ?? throw PurchasingException::make('unit_invalid', ['product' => $product->label()]);
            $quantity = $this->decimal($row['quantity'] ?? null, 4, 'quantity_invalid');

            if (! $quantity->isPositive()) {
                throw PurchasingException::make('quantity_invalid');
            }

            $price = Money::of($this->decimal(blank($row['unit_price'] ?? null) ? '0' : $row['unit_price'], 2, 'price_invalid'));
            $amount = $price->multipliedBy($quantity);
            [$percent, $discount] = $this->discount($row, $amount);

            if ($discount->isGreaterThan($amount)) {
                throw PurchasingException::make('discount_exceeds_amount', ['product' => $product->label()]);
            }

            $vatApplicable = $product->is_vat_applicable;
            $withholdingApplicable = $product->type === ProductType::Service;

            $inputs[] = new TaxLineInput($amount, $discount, $vatApplicable, $withholdingApplicable, $index);
            $lines[] = [
                'line_no' => $index + 1,
                'product_id' => $product->id,
                'unit_id' => (int) $row['unit_id'],
                'quantity' => (string) $quantity,
                'ratio' => (string) BigDecimal::of((string) $ratio)->toScale(4),
                'base_quantity' => (string) $quantity->multipliedBy((string) $ratio)->toScale(4, RoundingMode::HalfUp),
                'unit_price' => $price,
                'discount_percent' => $percent === null ? null : (string) $percent,
                'discount' => $discount,
                'amount' => $amount,
                'is_vat_applicable' => $vatApplicable,
                'is_withholding_applicable' => $withholdingApplicable,
                'notes' => filled($row['notes'] ?? null) ? (string) $row['notes'] : null,
            ];
        }

        $documentDiscount = Money::of($this->decimal(blank($data['document_discount'] ?? null) ? '0' : $data['document_discount'], 2, 'price_invalid'));
        $additionalCost = Money::of($this->decimal(blank($data['additional_cost'] ?? null) ? '0' : $data['additional_cost'], 2, 'additional_cost_invalid'));

        if ($additionalCost->isNegative()) {
            throw PurchasingException::make('additional_cost_invalid');
        }

        $tax = $this->calculator->calculate(new TaxDocumentInput(
            lines: $inputs,
            pricesIncludeVat: (bool) ($data['prices_include_vat'] ?? false),
            chargesVat: $supplier->is_pkp,
            vatRate: $vatRate?->toData(),
            withholdingRate: $withholdingRate?->toData(),
            documentDiscount: $documentDiscount,
            rounding: $settings->rounding,
        ));

        $capitalized = ! $settings->isPkp && $tax->vat->isPositive();
        $weights = [];

        foreach ($tax->lines as $result) {
            $weights[$result->key] = $result->dpp->getAmount();
        }

        $shares = ProportionalAllocator::allocate($additionalCost->getAmount(), $weights, Money::SCALE);

        foreach ($tax->lines as $result) {
            $share = Money::of($shares[$result->key]);
            $lines[$result->key] += [
                'dpp' => $result->dpp,
                'vat_base' => $result->vatBase,
                'vat' => $result->vat,
                'withholding_base' => $result->withholdingBase,
                'withholding' => $result->withholding,
                'additional_cost' => $share,
                'cost_amount' => $result->dpp->plus($share)->plus($capitalized ? $result->vat : Money::zero()),
            ];
        }

        $total = $tax->total()->plus($additionalCost);

        return new PurchaseCalculation($lines, [
            'subtotal' => $tax->subtotal,
            'line_discount' => $tax->lineDiscount,
            'document_discount' => $tax->documentDiscount,
            'dpp' => $tax->dpp,
            'vat_base' => $tax->vatBase,
            'vat' => $tax->vat,
            'withholding_base' => $tax->withholdingBase,
            'withholding' => $tax->withholding,
            'additional_cost' => $additionalCost,
            'total' => $total,
            'payable' => $total->minus($tax->withholding),
        ], $capitalized, $vatRate, $withholdingRate);
    }

    /**
     * @param  list<TaxType>  $types
     */
    private function rate(mixed $id, array $types, CarbonImmutable $date): ?TaxRate
    {
        if (blank($id)) {
            return null;
        }

        $rate = TaxRate::query()->effectiveOn($date)->find((int) $id);

        if ($rate === null || ! in_array($rate->type, $types, true)) {
            throw PurchasingException::make('tax_rate_invalid');
        }

        return $rate;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{0: BigDecimal|null, 1: Money}
     */
    private function discount(array $row, Money $amount): array
    {
        if (filled($row['discount_percent'] ?? null)) {
            $percent = $this->decimal($row['discount_percent'], 4, 'discount_invalid');

            if ($percent->isGreaterThan(100)) {
                throw PurchasingException::make('discount_invalid');
            }

            return [$percent, Money::of($amount->getAmount()->multipliedBy($percent)->dividedBy(100, 2, RoundingMode::HalfUp))];
        }

        return [null, Money::of($this->decimal(blank($row['discount'] ?? null) ? '0' : $row['discount'], 2, 'discount_invalid'))];
    }

    private function decimal(mixed $value, int $scale, string $error): BigDecimal
    {
        try {
            return NumberInput::decimal($value, $scale);
        } catch (MasterDataException) {
            throw PurchasingException::make($error);
        }
    }
}
