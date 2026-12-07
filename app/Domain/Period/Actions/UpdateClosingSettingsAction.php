<?php

declare(strict_types=1);

namespace App\Domain\Period\Actions;

use App\Domain\Accounting\Enums\AccountMappingKey;
use App\Domain\Accounting\Services\AccountMappingService;
use App\Domain\Period\Exceptions\PeriodException;
use App\Domain\Period\Services\ClosingSettings;
use App\Domain\Tenancy\Enums\Permission;
use App\Models\User;

/**
 * Pengaturan tutup tahun (PRD 11.3 langkah 3): tutup Prive ke Modal. Hanya pemegang hak tutup tahun (Owner).
 */
final class UpdateClosingSettingsAction
{
    public function __construct(
        private readonly ClosingSettings $settings,
        private readonly AccountMappingService $mappings,
    ) {}

    public function execute(User $actor, bool $closeDrawingToCapital): void
    {
        if (! $actor->can(Permission::PeriodCloseYear->value)) {
            throw PeriodException::make('forbidden');
        }

        if ($closeDrawingToCapital) {
            // Kedua akun default wajib ada agar jurnal penutup bisa dibuat.
            $this->mappings->account(AccountMappingKey::OwnerDrawing);
            $this->mappings->account(AccountMappingKey::OwnerCapital);
        }

        $this->settings->setCloseDrawingToCapital($closeDrawingToCapital);
    }
}
