<?php

declare(strict_types=1);

namespace App\Domain\Purchasing\Services;

use App\Domain\Inventory\Enums\ProductType;
use App\Domain\Purchasing\Exceptions\PurchasingException;
use App\Domain\Purchasing\Models\PurchaseInvoice;
use App\Domain\Purchasing\Models\PurchaseInvoiceLine;
use App\Domain\Purchasing\Models\PurchaseReturnLine;
use App\Domain\Sales\Enums\SalesDocumentStatus;
use App\Domain\Shared\Exceptions\MasterDataException;
use App\Domain\Shared\Support\NumberInput;
use App\Support\Money\Money;
use App\Support\Quantity\Decimal;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Nilai retur pembelian dari baris faktur asal (D-075): DPP dan PPN sebanding qty yang diretur.
 * Bila sisa qty baris diretur seluruhnya, nilainya = sisa nilai baris (tanpa selisih pembulatan).
 * Hanya barang (stok/non-stok) yang bisa diretur; biaya tambahan tidak dikembalikan.
 */
final class PurchaseReturnCalculator
{
    /**
     * Baris dengan qty kosong/nol dilewati: form retur menampilkan semua baris faktur asal.
     *
     * @param  array<mixed>  $rows
     * @return array{lines: list<array<string, mixed>>, totals: array<string, Money>, has_stock: bool}
     */
    public function calculate(PurchaseInvoice $invoice, array $rows): array
    {
        $rows = array_values(array_filter($rows, fn (mixed $row): bool => is_array($row) && filled($row['purchase_invoice_line_id'] ?? null) && filled($row['quantity'] ?? null)
            && preg_match('/^0*(\.0*)?$/', trim((string) $row['quantity'])) !== 1));

        if ($rows === []) {
            throw PurchasingException::make('lines_required');
        }

        $invoiceLines = $invoice->lines()->with('product')->get()->keyBy('id');
        $requested = [];
        $lines = [];
        $dpp = Money::zero();
        $vat = Money::zero();
        $hasStock = false;

        foreach ($rows as $index => $row) {
            /** @var PurchaseInvoiceLine|null $line */
            $line = $invoiceLines->get((int) $row['purchase_invoice_line_id']);

            if ($line === null) {
                throw PurchasingException::make('return_line_invalid');
            }

            if ($line->product->type === ProductType::Service) {
                throw PurchasingException::make('return_service_invalid', ['product' => $line->product->label()]);
            }

            try {
                $quantity = NumberInput::decimal($row['quantity'], 4);
            } catch (MasterDataException) {
                throw PurchasingException::make('quantity_invalid');
            }

            if (! $quantity->isPositive()) {
                throw PurchasingException::make('quantity_invalid');
            }

            $base = Decimal::qty($quantity->multipliedBy((string) $line->ratio));
            $requested[$line->id] = ($requested[$line->id] ?? BigDecimal::zero())->plus($base);
            $remaining = Decimal::qty((string) $line->base_quantity)->minus((string) $line->returned_quantity);

            if ($requested[$line->id]->isGreaterThan($remaining)) {
                throw PurchasingException::make('return_quantity_exceeded', [
                    'product' => $line->product->label(),
                    'available' => Decimal::display($remaining->dividedBy((string) $line->ratio, 4, RoundingMode::Down)),
                ]);
            }

            $full = $requested[$line->id]->isEqualTo($remaining);
            [$lineDpp, $lineVat] = $this->share($line, $base, $full);
            $isStock = $line->product->type === ProductType::Stock;
            $hasStock = $hasStock || $isStock;

            $lines[] = [
                'purchase_invoice_line_id' => $line->id,
                'line_no' => $index + 1,
                'product_id' => $line->product_id,
                'unit_id' => $line->unit_id,
                'quantity' => (string) $quantity,
                'ratio' => (string) $line->ratio,
                'base_quantity' => (string) $base,
                'unit_price' => $line->unit_price,
                'dpp' => $lineDpp,
                'vat' => $lineVat,
                // Non-stok: beban dikreditkan sebesar nilai beli. Stok: biaya rata-rata diisi saat posting.
                'cost_amount' => $isStock ? null : $this->purchaseValue($invoice, $lineDpp, $lineVat),
                'notes' => filled($row['notes'] ?? null) ? (string) $row['notes'] : null,
            ];

            $dpp = $dpp->plus($lineDpp);
            $vat = $vat->plus($lineVat);
        }

        return [
            'lines' => $lines,
            'totals' => ['dpp' => $dpp, 'vat' => $vat, 'total' => $dpp->plus($vat)],
            'has_stock' => $hasStock,
        ];
    }

    /**
     * Nilai beli yang dikembalikan = DPP, ditambah PPN bila PPN faktur asal dikapitalisasi (perusahaan tidak PKP).
     */
    public function purchaseValue(PurchaseInvoice $invoice, Money $dpp, Money $vat): Money
    {
        return $invoice->vat_capitalized ? $dpp->plus($vat) : $dpp;
    }

    /**
     * @return array{0: Money, 1: Money}
     */
    private function share(PurchaseInvoiceLine $line, BigDecimal $base, bool $full): array
    {
        $previous = PurchaseReturnLine::query()
            ->where('purchase_invoice_line_id', $line->id)
            ->whereHas('purchaseReturn', fn ($query) => $query->where('status', SalesDocumentStatus::Posted->value))
            ->get();

        $portion = fn (Money $value, callable $returned): Money => $full
            ? $value->minus(Money::sum($previous->map($returned)))
            : Money::of($value->getAmount()->multipliedBy($base)->dividedBy((string) $line->base_quantity, Money::SCALE, RoundingMode::HalfUp));

        return [
            $portion($line->dpp, fn (PurchaseReturnLine $row): Money => $row->dpp),
            $portion($line->vat, fn (PurchaseReturnLine $row): Money => $row->vat),
        ];
    }
}
