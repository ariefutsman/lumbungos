<?php

declare(strict_types=1);

namespace App\Domain\Sales\Services;

use App\Domain\Tenancy\Models\CompanySetting;

/**
 * Pengaturan penjualan perusahaan aktif: blokir faktur yang melebihi batas kredit (PRD 7.2, D-063). Bawaan: hanya peringatan.
 */
final class SalesSettingsService
{
    public const BLOCK_OVER_CREDIT_LIMIT = 'sales.block_over_credit_limit';

    public function blocksOverCreditLimit(): bool
    {
        return (bool) CompanySetting::query()->where('key', self::BLOCK_OVER_CREDIT_LIMIT)->value('value');
    }

    public function setBlockOverCreditLimit(bool $block): void
    {
        CompanySetting::query()->updateOrCreate(['key' => self::BLOCK_OVER_CREDIT_LIMIT], ['value' => $block]);
    }
}
