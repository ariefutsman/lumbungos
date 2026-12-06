<?php

declare(strict_types=1);

namespace App\Domain\Sales\Services;

use App\Domain\Inventory\Enums\ProductType;
use App\Domain\Inventory\Models\Product;
use App\Domain\Inventory\Models\ProductUnit;
use App\Domain\Sales\DTOs\InvoiceCalculation;
use App\Domain\Sales\Exceptions\SalesException;
use App\Domain\Shared\Exceptions\MasterDataException;
use App\Domain\Shared\Support\NumberInput;
use App\Domain\Tax\DTOs\TaxDocumentInput;
use App\Domain\Tax\DTOs\TaxLineInput;
use App\Domain\Tax\Enums\TaxType;
use App\Domain\Tax\Models\TaxRate;
use App\Domain\Tax\Services\TaxCalculator;
use App\Domain\Tax\Services\TaxSettingsService;
use App\Support\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * Menghitung baris & pajak faktur penjualan (PRD 7.2, 9.3) dengan TaxCalculator.
 *
 * - Harga satuan per satuan yang dipilih; qty satuan dasar = qty × rasio konversi produk.
 * - Diskon baris: persen (dibulatkan HALF_UP ke sen) atau nominal.
 * - PPN hanya bila perusahaan PKP; baris kena PPN mengikuti produk. PPh dipotong hanya dari baris jasa (D-058).
 */
final class SalesInvoiceCalculator
{
    public function __construct(
        private readonly TaxCalculator $calculator,
        private readonly TaxSettingsService $taxSettings,
    ) {}

    /**
     * @param  array<string, mixed>  $data  date, prices_include_vat, vat_rate_id, withholding_rate_id, document_discount, lines[]
     */
    public function calculate(array $data, CarbonImmutable $date): InvoiceCalculation
    {
        $settings = $this->taxSettings->get();
        $vatRate = $settings->isPkp ? $this->rate($data['vat_rate_id'] ?? null, [TaxType::Vat], $date) : null;
        $withholdingRate = $this->rate($data['withholding_rate_id'] ?? null, [TaxType::Pph23, TaxType::Pph42], $date);

        $rows = array_values(array_filter((array) ($data['lines'] ?? []), fn (mixed $row): bool => is_array($row) && filled($row['product_id'] ?? null)));

        if ($rows === []) {
            throw SalesException::make('lines_required');
        }

        $lines = [];
        $inputs = [];

        foreach ($rows as $index => $row) {
            $product = Product::query()->with('category')->find((int) $row['product_id']);

            if ($product === null || ! $product->is_active) {
                throw SalesException::make('product_invalid');
            }

            $ratio = ProductUnit::query()->where('product_id', $product->id)->where('unit_id', (int) ($row['unit_id'] ?? 0))->value('ratio')
                ?? throw SalesException::make('unit_invalid', ['product' => $product->label()]);
            $quantity = $this->decimal($row['quantity'] ?? null, 4, 'quantity_invalid');

            if (! $quantity->isPositive()) {
                throw SalesException::make('quantity_invalid');
            }

            $price = Money::of($this->decimal($row['unit_price'] ?? '0', 2, 'price_invalid'));
            $amount = $price->multipliedBy($quantity);
            [$percent, $discount] = $this->discount($row, $amount);

            if ($discount->isGreaterThan($amount)) {
                throw SalesException::make('discount_exceeds_amount', ['product' => $product->label()]);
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

        $tax = $this->calculator->calculate(new TaxDocumentInput(
            lines: $inputs,
            pricesIncludeVat: (bool) ($data['prices_include_vat'] ?? false),
            chargesVat: $settings->isPkp,
            vatRate: $vatRate?->toData(),
            withholdingRate: $withholdingRate?->toData(),
            documentDiscount: $documentDiscount,
            rounding: $settings->rounding,
        ));

        foreach ($tax->lines as $result) {
            $lines[$result->key] += [
                'dpp' => $result->dpp,
                'vat_base' => $result->vatBase,
                'vat' => $result->vat,
                'withholding_base' => $result->withholdingBase,
                'withholding' => $result->withholding,
            ];
        }

        return new InvoiceCalculation($lines, $tax, $vatRate, $withholdingRate);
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
            throw SalesException::make('tax_rate_invalid');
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
                throw SalesException::make('discount_invalid');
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
            throw SalesException::make($error);
        }
    }
}
