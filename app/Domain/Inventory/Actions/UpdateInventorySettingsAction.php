<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Actions;

use App\Domain\Inventory\Services\InventorySettingsService;

/**
 * Pengaturan persediaan perusahaan (PRD 7.6): izinkan stok minus (D-048). Owner & Admin.
 */
final class UpdateInventorySettingsAction
{
    public function __construct(private readonly InventorySettingsService $settings) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data): void
    {
        $allow = (bool) ($data['allow_negative_stock'] ?? false);

        if ($allow === $this->settings->allowsNegativeStock()) {
            return;
        }

        $this->settings->setAllowNegativeStock($allow);

        activity('inventory')
            ->withProperties(['allow_negative_stock' => $allow])
            ->log(__('inventory.settings.changed_log'));
    }
}
