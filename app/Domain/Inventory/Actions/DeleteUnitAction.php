<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Actions;

use App\Domain\Inventory\Models\Unit;
use App\Domain\Shared\Exceptions\MasterDataException;

/**
 * Satuan yang sudah dipakai produk tidak boleh dihapus (cukup dinonaktifkan).
 */
final class DeleteUnitAction
{
    public function execute(Unit $unit): void
    {
        if ($reason = $this->blockingReason($unit)) {
            throw MasterDataException::make($reason);
        }

        $unit->delete();
    }

    public function blockingReason(Unit $unit): ?string
    {
        return $unit->isUsed() ? 'unit_in_use' : null;
    }
}
