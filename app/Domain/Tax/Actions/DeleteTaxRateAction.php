<?php

declare(strict_types=1);

namespace App\Domain\Tax\Actions;

use App\Domain\Tax\Exceptions\TaxException;
use App\Domain\Tax\Models\TaxRate;

/**
 * Hapus tarif (soft delete). Tarif PPN default tidak boleh dihapus.
 * Pemeriksaan pemakaian di dokumen ditambahkan saat modul transaksi dibuat; sampai saat itu nonaktifkan saja bila ragu.
 */
final class DeleteTaxRateAction
{
    public function __construct(private readonly SaveTaxRateAction $save) {}

    public function execute(TaxRate $rate): void
    {
        if ($reason = $this->blockingReason($rate)) {
            throw TaxException::make($reason);
        }

        $rate->delete();
    }

    public function blockingReason(TaxRate $rate): ?string
    {
        return $this->save->isDefaultVatRate($rate) ? 'default_vat_rate_locked' : null;
    }
}
