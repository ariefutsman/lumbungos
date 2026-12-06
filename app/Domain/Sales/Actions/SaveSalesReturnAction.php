<?php

declare(strict_types=1);

namespace App\Domain\Sales\Actions;

use App\Domain\Inventory\Services\StockDocumentRules;
use App\Domain\Sales\Enums\SalesInvoiceKind;
use App\Domain\Sales\Exceptions\SalesException;
use App\Domain\Sales\Models\SalesInvoice;
use App\Domain\Sales\Models\SalesReturn;
use App\Domain\Sales\Services\SalesDocumentRules;
use App\Domain\Sales\Services\SalesReturnCalculator;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Simpan draft retur penjualan (PRD 7.2, D-061). Wajib merujuk faktur posted; qty retur ≤ qty terjual − qty sudah diretur.
 *
 * Baris: sales_invoice_line_id, quantity (dalam satuan baris faktur), notes.
 */
final class SaveSalesReturnAction
{
    public function __construct(
        private readonly SalesDocumentRules $rules,
        private readonly StockDocumentRules $stockRules,
        private readonly SalesReturnCalculator $calculator,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(User $actor, array $data, ?SalesReturn $return = null): SalesReturn
    {
        return DB::transaction(function () use ($actor, $data, $return): SalesReturn {
            if ($return !== null) {
                $return = $this->rules->lockDraft($return);
                $this->rules->ensureBranch($actor, $return->branch_id);
            }

            $invoice = $this->invoice($data['sales_invoice_id'] ?? null);
            $this->rules->ensureBranch($actor, $invoice->branch_id);
            $date = $this->rules->date($data['date'] ?? null);

            if ($date->lessThan($invoice->date)) {
                throw SalesException::make('return_date_invalid');
            }

            $calculation = $this->calculator->calculate($invoice, (array) ($data['lines'] ?? []));
            $warehouseId = null;

            if ($calculation['has_stock']) {
                $warehouseId = $this->stockRules->warehouse($actor, $data['warehouse_id'] ?? $invoice->warehouse_id)->id;
            }

            $return ??= new SalesReturn;
            $return->fill([
                'date' => $date,
                'branch_id' => $invoice->branch_id,
                'warehouse_id' => $warehouseId,
                'customer_id' => $invoice->customer_id,
                'sales_invoice_id' => $invoice->id,
                'notes' => filled($data['notes'] ?? null) ? (string) $data['notes'] : null,
                ...$calculation['totals'],
            ])->save();

            $return->lines()->delete();
            $return->lines()->createMany($calculation['lines']);

            return $return->refresh();
        });
    }

    private function invoice(mixed $id): SalesInvoice
    {
        $invoice = SalesInvoice::query()->find((int) $id);

        if ($invoice === null || ! $invoice->isPosted() || $invoice->kind === SalesInvoiceKind::Opening) {
            throw SalesException::make('return_invoice_invalid');
        }

        return $invoice;
    }
}
