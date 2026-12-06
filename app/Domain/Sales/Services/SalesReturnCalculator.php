<?php

declare(strict_types=1);

namespace App\Domain\Sales\Services;

use App\Domain\Inventory\Enums\ProductType;
use App\Domain\Sales\Enums\SalesDocumentStatus;
use App\Domain\Sales\Exceptions\SalesException;
use App\Domain\Sales\Models\SalesInvoice;
use App\Domain\Sales\Models\SalesInvoiceLine;
use App\Domain\Sales\Models\SalesReturnLine;
use App\Domain\Shared\Exceptions\MasterDataException;
use App\Domain\Shared\Support\NumberInput;
use App\Support\Money\Money;
use App\Support\Quantity\Decimal;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Nilai retur dari baris faktur asal (D-061): DPP, PPN, dan HPP sebanding qty yang diretur.
 * Bila sisa qty baris diretur seluruhnya, nilainya = sisa nilai baris (tanpa selisih pembulatan).
 */
final class SalesReturnCalculator
{
    /**
     * Baris dengan qty kosong/nol dilewati: form retur menampilkan semua baris faktur asal.
     *
     * @param  array<mixed>  $rows
     * @return array{lines: list<array<string, mixed>>, totals: array<string, Money>, has_stock: bool}
     */
    public function calculate(SalesInvoice $invoice, array $rows): array
    {
        $rows = array_values(array_filter($rows, fn (mixed $row): bool => is_array($row) && filled($row['sales_invoice_line_id'] ?? null) && filled($row['quantity'] ?? null)
            && preg_match('/^0*(\.0*)?$/', trim((string) $row['quantity'])) !== 1));

        if ($rows === []) {
            throw SalesException::make('lines_required');
        }

        $invoiceLines = $invoice->lines()->with('product')->get()->keyBy('id');
        $requested = [];
        $lines = [];
        $dpp = Money::zero();
        $vat = Money::zero();
        $hasStock = false;

        foreach ($rows as $index => $row) {
            /** @var SalesInvoiceLine|null $line */
            $line = $invoiceLines->get((int) $row['sales_invoice_line_id']);

            if ($line === null) {
                throw SalesException::make('return_line_invalid');
            }

            try {
                $quantity = NumberInput::decimal($row['quantity'], 4);
            } catch (MasterDataException) {
                throw SalesException::make('quantity_invalid');
            }

            if (! $quantity->isPositive()) {
                throw SalesException::make('quantity_invalid');
            }

            $base = Decimal::qty($quantity->multipliedBy((string) $line->ratio));
            $requested[$line->id] = ($requested[$line->id] ?? BigDecimal::zero())->plus($base);
            $remaining = Decimal::qty((string) $line->base_quantity)->minus((string) $line->returned_quantity);

            if ($requested[$line->id]->isGreaterThan($remaining)) {
                throw SalesException::make('return_quantity_exceeded', [
                    'product' => $line->product?->label(),
                    'available' => Decimal::display($remaining->dividedBy((string) $line->ratio, 4, RoundingMode::Down)),
                ]);
            }

            $full = $requested[$line->id]->isEqualTo($remaining);
            [$lineDpp, $lineVat, $cogs] = $this->share($line, $base, $full);
            $hasStock = $hasStock || $line->product?->type === ProductType::Stock;

            $lines[] = [
                'sales_invoice_line_id' => $line->id,
                'line_no' => $index + 1,
                'product_id' => $line->product_id,
                'unit_id' => $line->unit_id,
                'quantity' => (string) $quantity,
                'ratio' => (string) $line->ratio,
                'base_quantity' => (string) $base,
                'unit_price' => $line->unit_price,
                'dpp' => $lineDpp,
                'vat' => $lineVat,
                'cogs_amount' => $cogs,
                'notes' => filled($row['notes'] ?? null) ? (string) $row['notes'] : null,
            ];

            $dpp = $dpp->plus($lineDpp);
            $vat = $vat->plus($lineVat);
        }

        $totals = array_fill_keys(['subtotal', 'line_discount', 'document_discount', 'vat_base', 'withholding_base', 'withholding'], Money::zero());

        return [
            'lines' => $lines,
            'totals' => [...$totals, 'subtotal' => $dpp, 'dpp' => $dpp, 'vat' => $vat, 'total' => $dpp->plus($vat)],
            'has_stock' => $hasStock,
        ];
    }

    /**
     * @return array{0: Money, 1: Money, 2: Money|null}
     */
    private function share(SalesInvoiceLine $line, BigDecimal $base, bool $full): array
    {
        $previous = SalesReturnLine::query()
            ->where('sales_invoice_line_id', $line->id)
            ->whereHas('salesReturn', fn ($query) => $query->where('status', SalesDocumentStatus::Posted->value))
            ->get();

        $portion = fn (Money $value, callable $returned): Money => $full
            ? $value->minus(Money::sum($previous->map($returned)))
            : Money::of($value->getAmount()->multipliedBy($base)->dividedBy((string) $line->base_quantity, Money::SCALE, RoundingMode::HalfUp));

        $cogs = $line->cogs_amount === null ? null : $portion($line->cogs_amount, fn (SalesReturnLine $row): Money => $row->cogs_amount ?? Money::zero());

        return [
            $portion($line->dpp, fn (SalesReturnLine $row): Money => $row->dpp),
            $portion($line->vat, fn (SalesReturnLine $row): Money => $row->vat),
            $cogs,
        ];
    }
}
