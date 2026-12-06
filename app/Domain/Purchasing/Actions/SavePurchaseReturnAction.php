<?php

declare(strict_types=1);

namespace App\Domain\Purchasing\Actions;

use App\Domain\Inventory\Services\StockDocumentRules;
use App\Domain\Purchasing\Enums\PurchaseInvoiceKind;
use App\Domain\Purchasing\Exceptions\PurchasingException;
use App\Domain\Purchasing\Models\PurchaseInvoice;
use App\Domain\Purchasing\Models\PurchaseReturn;
use App\Domain\Purchasing\Services\PurchaseDocumentRules;
use App\Domain\Purchasing\Services\PurchaseReturnCalculator;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Simpan draft retur pembelian (PRD 7.3, D-075). Wajib merujuk faktur pembelian posted; qty retur ≤ qty dibeli − qty sudah diretur.
 *
 * Baris: purchase_invoice_line_id, quantity (dalam satuan baris faktur), notes.
 */
final class SavePurchaseReturnAction
{
    public function __construct(
        private readonly PurchaseDocumentRules $rules,
        private readonly StockDocumentRules $stockRules,
        private readonly PurchaseReturnCalculator $calculator,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(User $actor, array $data, ?PurchaseReturn $return = null): PurchaseReturn
    {
        return DB::transaction(function () use ($actor, $data, $return): PurchaseReturn {
            if ($return !== null) {
                $return = $this->rules->lockDraft($return);
                $this->rules->ensureBranch($actor, $return->branch_id);
            }

            $invoice = $this->invoice($data['purchase_invoice_id'] ?? null);
            $this->rules->ensureBranch($actor, $invoice->branch_id);
            $date = $this->rules->date($data['date'] ?? null);

            if ($date->lessThan($invoice->date)) {
                throw PurchasingException::make('return_date_invalid');
            }

            $calculation = $this->calculator->calculate($invoice, (array) ($data['lines'] ?? []));
            $warehouseId = null;

            if ($calculation['has_stock']) {
                $warehouse = $this->stockRules->warehouse($actor, $data['warehouse_id'] ?? $invoice->warehouse_id);

                // Jurnal retur memakai cabang faktur asal, jadi barang harus keluar dari gudang cabang yang sama.
                if ($warehouse->branch_id !== $invoice->branch_id) {
                    throw PurchasingException::make('return_warehouse_invalid');
                }

                $warehouseId = $warehouse->id;
            }

            $return ??= new PurchaseReturn;
            $return->fill([
                'date' => $date,
                'branch_id' => $invoice->branch_id,
                'warehouse_id' => $warehouseId,
                'supplier_id' => $invoice->supplier_id,
                'purchase_invoice_id' => $invoice->id,
                'notes' => filled($data['notes'] ?? null) ? (string) $data['notes'] : null,
                ...$calculation['totals'],
            ])->save();

            $return->lines()->delete();
            $return->lines()->createMany($calculation['lines']);

            return $return->refresh();
        });
    }

    private function invoice(mixed $id): PurchaseInvoice
    {
        $invoice = PurchaseInvoice::query()->find((int) $id);

        if ($invoice === null || ! $invoice->isPosted() || $invoice->kind === PurchaseInvoiceKind::Opening) {
            throw PurchasingException::make('return_invoice_invalid');
        }

        return $invoice;
    }
}
