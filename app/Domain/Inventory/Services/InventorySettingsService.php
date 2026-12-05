<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Services;

use App\Domain\Tenancy\Models\CompanySetting;

/**
 * Pengaturan persediaan perusahaan aktif (PRD 7.2: `allow_negative_stock`, bawaan false).
 */
final class InventorySettingsService
{
    public const ALLOW_NEGATIVE_STOCK = 'inventory.allow_negative_stock';

    public function allowsNegativeStock(): bool
    {
        return (bool) CompanySetting::query()->where('key', self::ALLOW_NEGATIVE_STOCK)->value('value');
    }

    public function setAllowNegativeStock(bool $allow): void
    {
        CompanySetting::query()->updateOrCreate(['key' => self::ALLOW_NEGATIVE_STOCK], ['value' => $allow]);
    }
}
