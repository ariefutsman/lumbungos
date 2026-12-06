<?php

declare(strict_types=1);

namespace App\Domain\Sales\Actions;

use App\Domain\Sales\Services\SalesSettingsService;

/**
 * Pengaturan penjualan (D-063): blokir faktur yang melebihi batas kredit. Owner & Admin.
 */
final class UpdateSalesSettingsAction
{
    public function __construct(private readonly SalesSettingsService $settings) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data): void
    {
        $block = (bool) ($data['block_over_credit_limit'] ?? false);

        if ($block === $this->settings->blocksOverCreditLimit()) {
            return;
        }

        $this->settings->setBlockOverCreditLimit($block);

        activity('sales')
            ->withProperties(['block_over_credit_limit' => $block])
            ->log(__('sales.settings.changed_log'));
    }
}
