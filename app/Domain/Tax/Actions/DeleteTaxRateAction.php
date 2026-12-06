<?php

declare(strict_types=1);

namespace App\Domain\Tax\Actions;

use App\Domain\Shared\Services\MasterUsageService;
use App\Domain\Tax\Exceptions\TaxException;
use App\Domain\Tax\Models\TaxRate;

/**
 * Hapus tarif (soft delete). Tarif PPN default dan tarif yang sudah dipakai transaksi (D-086) tidak boleh dihapus.
 */
final class DeleteTaxRateAction
{
    public function __construct(
        private readonly SaveTaxRateAction $save,
        private readonly MasterUsageService $usage,
    ) {}

    public function execute(TaxRate $rate): void
    {
        if ($reason = $this->blockingReason($rate)) {
            throw TaxException::make($reason);
        }

        $rate->delete();
    }

    public function blockingReason(TaxRate $rate): ?string
    {
        if ($this->save->isDefaultVatRate($rate)) {
            return 'default_vat_rate_locked';
        }

        return $this->usage->isUsed($rate) ? 'rate_in_use' : null;
    }
}
